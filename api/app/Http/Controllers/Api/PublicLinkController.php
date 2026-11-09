<?php

namespace App\Http\Controllers\Api;

use App\Enums\ActivityLevel;
use App\Enums\CheckInStatus;
use App\Enums\ClientGoal;
use App\Enums\LinkPurpose;
use App\Enums\PhotoPose;
use App\Enums\Sex;
use App\Http\Controllers\Controller;
use App\Mail\DeletionRequested;
use App\Models\CheckIn;
use App\Models\Client;
use App\Models\ClientLink;
use App\Models\DeletionRequest;
use App\Models\IntakeResponse;
use App\Models\NutritionEntry;
use App\Models\Report;
use App\Services\Billing\BillingStatus;
use App\Services\ClientHome;
use App\Services\ClientLinks;
use App\Services\DeviceVerification;
use App\Services\Nutrition;
use App\Services\NutritionFormula;
use App\Services\PhotoStorage;
use App\Services\SuggestionRules;
use App\Support\CheckInForm;
use App\Support\Consent;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

/**
 * Endpoints for the client pages. No login: the link token in the URL is the
 * only credential.
 *
 * - A home link opens the client's personal page: a to-do list with the intake
 *   (when the coach asked for it) and the open check-in. If the coach turned on
 *   "email code on new devices", home links also need a confirmed device
 *   (X-Device-Token header).
 * - Older intake and check-in links work only for their own form.
 *
 * These routes run without the session/cookie middleware (see routes/api.php),
 * so no coach is ever "logged in" here and nothing is scoped by a session.
 * Unknown, expired and revoked links all get the same 404.
 */
class PublicLinkController extends Controller
{
    public function __construct(
        private ClientLinks $links,
        private ClientHome $home,
        private DeviceVerification $devices,
        private Nutrition $nutrition,
        private BillingStatus $billing,
    ) {}

    public function show(Request $request, string $token): JsonResponse
    {
        $link = $this->resolveOrFail($request, $token, allowWhenPaused: true);
        $client = $link->client;
        $coach = $client->coach;

        // The coach's account is paused: show a "temporarily unavailable" page (deleting data still works).
        if ($this->billing->isReadOnly($coach)) {
            return response()->json(['data' => [
                'purpose' => $link->purpose,
                'unavailable' => true,
                'coach_name' => $coach->displayName(),
                'client_first_name' => $client->firstName(),
                'unit_system' => $coach->unit_system,
                'deletion_requested' => $client->deletionRequests()->withoutGlobalScopes()->whereNull('dismissed_at')->exists(),
            ]]);
        }

        $data = [
            'purpose' => $link->purpose,
            'coach_name' => $coach->displayName(),
            'client_first_name' => $client->firstName(),
            'unit_system' => $coach->unit_system,
            'deletion_requested' => $client->deletionRequests()->withoutGlobalScopes()->whereNull('dismissed_at')->exists(),
            // Opaque per-client key, so form drafts saved in the browser carry over between links.
            'client_key' => DeviceVerification::scope($client),
        ];

        if ($link->purpose === LinkPurpose::Home) {
            $data['tasks'] = $this->home->tasks($client);
            $data['next_check_in'] = $this->home->nextCheckInDate($client);
            $data['plan'] = $this->plan($client);
            $data['nutrition'] = $this->nutrition->week($client, $this->nutrition->today($client));
        }

        if ($this->canDoIntake($link)) {
            $data['intake'] = [
                'goal' => $client->goal,
                'consent' => ['version' => Consent::VERSION, 'paragraphs' => Consent::paragraphs($coach)],
            ];
        }

        if ($checkIn = $this->checkInFor($link, required: false)) {
            $data['check_in'] = [
                'due_date' => $checkIn->due_date->toDateString(),
                'is_open' => $checkIn->isOpen(),
                'photos' => $checkIn->photos()->withoutGlobalScopes()->pluck('pose'),
                // Only the fields switched on, in the coach's order.
                'fields' => CheckInForm::enabled(CheckInForm::ofCheckIn($checkIn->form)),
            ];
        }

        return response()->json(['data' => $data]);
    }

    public function submitIntake(Request $request, string $token, NutritionFormula $formula): JsonResponse
    {
        $link = $this->resolveOrFail($request, $token);
        abort_unless($link->purpose !== LinkPurpose::CheckIn, 404, 'This link is not valid.');
        abort_unless($this->canDoIntake($link), 409, 'Your intake form has already been sent.');
        $client = $link->client;

        $data = $request->validate([
            'birth_date' => ['required', 'date', 'before:-14 years', 'after:-100 years'],
            'sex' => ['required', Rule::enum(Sex::class)],
            'height_cm' => ['required', 'numeric', 'between:100,250'],
            'weight_kg' => ['required', 'numeric', 'between:30,350'],
            'activity_level' => ['required', Rule::enum(ActivityLevel::class)],
            'goal' => ['required', Rule::enum(ClientGoal::class)],
            'measurements' => ['nullable', 'array'],
            'measurements.waist_cm' => ['nullable', 'numeric', 'between:30,250'],
            'measurements.hips_cm' => ['nullable', 'numeric', 'between:30,250'],
            'measurements.chest_cm' => ['nullable', 'numeric', 'between:30,250'],
            'answers' => ['present', 'array'], // every answer is optional
            'answers.goal_details' => ['nullable', 'string', 'max:2000'],
            'answers.target_weight_kg' => ['nullable', 'numeric', 'between:30,350'],
            'answers.medical_conditions' => ['nullable', 'string', 'max:2000'],
            'answers.medications' => ['nullable', 'string', 'max:2000'],
            'answers.injuries' => ['nullable', 'string', 'max:2000'],
            'answers.diet_history' => ['nullable', 'string', 'max:2000'],
            'answers.diet_style' => ['nullable', 'string', 'max:100'],
            'answers.allergies' => ['nullable', 'string', 'max:1000'],
            'answers.dislikes' => ['nullable', 'string', 'max:1000'],
            'answers.meals_per_day' => ['nullable', 'integer', 'between:1,8'],
            'consent' => ['accepted'],
            'consent_version' => ['required', Rule::in([Consent::VERSION])],
        ]);

        $sex = Sex::from($data['sex']);
        $activity = ActivityLevel::from($data['activity_level']);
        $goal = ClientGoal::from($data['goal']);
        $age = (int) now()->diffInYears($data['birth_date'], absolute: true);

        $suggestion = $formula->suggest(
            NutritionFormula::settingsFor($client->coach),
            $sex, $age, (float) $data['height_cm'], (float) $data['weight_kg'], $activity, $goal,
        );

        DB::transaction(function () use ($client, $data, $sex, $activity, $goal, $suggestion) {
            $client->forceFill([
                'sex' => $sex,
                'birth_date' => $data['birth_date'],
                'height_cm' => $data['height_cm'],
                'activity_level' => $activity,
                'goal' => $goal,
                'consented_at' => now(),
            ])->save();

            $intake = new IntakeResponse([
                'client_id' => $client->id,
                'answers' => array_filter($data['answers'] ?? [], fn ($v) => $v !== null && $v !== ''),
                'weight_kg' => $data['weight_kg'],
                'measurements' => array_filter($data['measurements'] ?? [], fn ($v) => $v !== null),
                'suggestion' => $suggestion,
                'consent_version' => $data['consent_version'],
                'consented_at' => now(),
            ]);
            $intake->coach_id = $client->coach_id;
            $intake->save();

            // The form is done: older single-purpose intake links stop working.
            // (Home links stay: the page now shows the intake as done.)
            $this->links->revoke($client, LinkPurpose::Intake);
        });

        // Nothing about the suggestion is returned: the coach approves it first.
        return response()->json(['message' => 'Thanks! Your coach will be in touch.'], 201);
    }

    public function uploadPhoto(Request $request, string $token, PhotoStorage $photos): JsonResponse
    {
        $link = $this->resolveOrFail($request, $token);
        abort_if($link->purpose === LinkPurpose::Intake, 404, 'This link is not valid.');
        $checkIn = $this->checkInFor($link);
        abort_unless($checkIn->isOpen(), 409, 'This check-in has already been submitted.');

        $data = $request->validate([
            // Only the photo slots this check-in's form has switched on.
            'pose' => ['required', Rule::enum(PhotoPose::class), Rule::in(CheckInForm::enabledPoses(CheckInForm::ofCheckIn($checkIn->form)))],
            'photo' => ['required', 'file', 'image', 'mimes:jpeg,png,webp', 'max:15360'],
        ], [
            'photo.mimes' => 'Please upload a JPEG, PNG or WebP photo.',
            'photo.max' => 'This photo is too large (15 MB max).',
        ]);

        $photo = $photos->store($request->file('photo'), $checkIn, PhotoPose::from($data['pose']));

        return response()->json(['data' => ['pose' => $photo->pose]], 201);
    }

    public function submitCheckIn(Request $request, string $token): JsonResponse
    {
        $link = $this->resolveOrFail($request, $token);
        abort_if($link->purpose === LinkPurpose::Intake, 404, 'This link is not valid.');
        $checkIn = $this->checkInFor($link);
        abort_unless($checkIn->isOpen(), 409, 'This check-in has already been submitted.');

        // The rules come from the form this check-in was sent with.
        $form = CheckInForm::ofCheckIn($checkIn->form);
        $enabled = collect(CheckInForm::enabled($form));
        $data = $request->validate(CheckInForm::answerRules($form), [], CheckInForm::answerAttributes($form));

        // Keep only answers to fields that are on this form.
        $measurementKeys = $enabled->where('type', 'measurement')->map(fn ($f) => $f['id'].'_cm')->all();
        $measurements = collect($data['measurements'] ?? [])->only($measurementKeys)->reject(fn ($v) => $v === null)->all();
        $customIds = $enabled->whereIn('type', CheckInForm::CUSTOM_TYPES)->pluck('id')->all();
        $answers = collect($data['answers'] ?? [])->only($customIds)->reject(fn ($v) => $v === null || $v === '')->all();

        DB::transaction(function () use ($checkIn, $data, $link, $measurements, $answers) {
            $checkIn->update([
                'weight_kg' => $data['weight_kg'],
                'measurements' => $measurements ?: null,
                'adherence' => $data['adherence'] ?? null,
                'notes' => $data['notes'] ?? null,
                'answers' => $answers ?: null,
                'status' => CheckInStatus::Submitted,
                'submitted_at' => now(),
            ]);

            // Older single-purpose links for this check-in stop working; home links stay.
            $this->links->revoke($link->client, LinkPurpose::CheckIn, $checkIn);
        });

        // A rule may now propose a calorie change for the coach to review.
        app(SuggestionRules::class)->evaluate($link->client, $checkIn->fresh());

        return response()->json(['message' => 'Check-in sent. Thank you!'], 201);
    }

    /** Any valid link can be used to ask for deletion. The coach is notified and confirms. */
    public function requestDeletion(Request $request, string $token): JsonResponse
    {
        $link = $this->resolveOrFail($request, $token, allowWhenPaused: true);
        $client = $link->client;

        $alreadyRequested = $client->deletionRequests()->withoutGlobalScopes()->whereNull('dismissed_at')->exists();
        if (! $alreadyRequested) {
            $request = new DeletionRequest(['client_id' => $client->id]);
            $request->coach_id = $client->coach_id;
            $request->save();

            Mail::to($client->coach->email)->queue(new DeletionRequested($client));
        }

        return response()->json([
            'message' => 'Your request has been sent. Your coach will delete your data.',
        ], 201);
    }

    /** Another week of nutrition (e.g. "last week"), for the personal page. */
    public function nutritionWeek(Request $request, string $token): JsonResponse
    {
        $link = $this->resolveHomeOrFail($request, $token);
        $data = $request->validate(['week' => ['required', 'date']]);

        return response()->json(['data' => $this->nutrition->week($link->client, CarbonImmutable::parse($data['week']))]);
    }

    /** Saves or corrects a day's totals, or a week's averages. Returns that week. */
    public function saveNutrition(Request $request, string $token): JsonResponse
    {
        $link = $this->resolveHomeOrFail($request, $token);
        $data = $request->validate([
            'kind' => ['required', Rule::in([NutritionEntry::DAY, NutritionEntry::WEEK])],
            'date' => ['required', 'date'],
            'calories' => ['required', 'integer', 'between:300,10000'],
            'protein_g' => ['nullable', 'integer', 'between:0,1000'],
            'carbs_g' => ['nullable', 'integer', 'between:0,2000'],
            'fat_g' => ['nullable', 'integer', 'between:0,1000'],
        ], [
            'calories.between' => 'Calories should be between 300 and 10,000.',
        ]);

        $date = CarbonImmutable::parse($data['date']);
        $this->nutrition->save($link->client, $data['kind'], $date, $data);

        return response()->json(['data' => $this->nutrition->week($link->client, $date)], 201);
    }

    /** Removes a day or a weekly average (e.g. to switch back to logging day by day). */
    public function deleteNutrition(Request $request, string $token): JsonResponse
    {
        $link = $this->resolveHomeOrFail($request, $token);
        $data = $request->validate([
            'kind' => ['required', Rule::in([NutritionEntry::DAY, NutritionEntry::WEEK])],
            'date' => ['required', 'date'],
        ]);

        $date = CarbonImmutable::parse($data['date']);
        $this->nutrition->delete($link->client, $data['kind'], $date);

        return response()->json(['data' => $this->nutrition->week($link->client, $date)]);
    }

    /** A 10-minute download link for the latest report the coach shared. */
    public function downloadReport(Request $request, string $token): JsonResponse
    {
        $link = $this->resolveHomeOrFail($request, $token);
        $report = $this->sharedReport($link->client) ?? abort(404, 'No report has been shared with you yet.');

        return response()->json(['data' => ['url' => $report->downloadUrl()]]);
    }

    private function sharedReport(Client $client): ?Report
    {
        return Report::withoutGlobalScopes()
            ->where('client_id', $client->id)
            ->where('status', 'ready')
            ->whereNotNull('shared_at')
            ->latest('shared_at')
            ->first();
    }

    /** Emails a 6-digit code to the client (home links, when the coach requires device codes). */
    public function sendDeviceCode(string $token): JsonResponse
    {
        $link = $this->resolveHomeForDeviceCheck($token);
        $this->devices->sendCode($link->client);

        return response()->json([
            'message' => 'We sent a code to '.DeviceVerification::emailHint($link->client->email).'.',
        ]);
    }

    /** Checks the code; the response holds the device token the browser keeps. */
    public function verifyDevice(Request $request, string $token): JsonResponse
    {
        $link = $this->resolveHomeForDeviceCheck($token);
        $data = $request->validate(['code' => ['required', 'digits:6']]);

        return response()->json([
            'data' => [
                'device_token' => $this->devices->verify($link->client, $data['code']),
                'device_scope' => DeviceVerification::scope($link->client),
            ],
        ], 201);
    }

    private function resolveOrFail(Request $request, string $token, bool $allowWhenPaused = false): ClientLink
    {
        $link = $this->links->resolve($token) ?? abort(404, 'This link is not valid.');

        if (! $allowWhenPaused && $this->billing->isReadOnly($link->client->coach)) {
            abort(response()->json([
                'message' => 'This page is temporarily unavailable. Please contact your coach.',
                'unavailable' => true,
            ], 423));
        }

        // The coach asked for an email code on new devices: home links need a confirmed device.
        if ($link->purpose === LinkPurpose::Home
            && $this->devices->required($link->client)
            && ! $this->devices->isTrusted($link->client, $request->header('X-Device-Token'))) {
            abort(response()->json([
                'message' => 'Please confirm this device with the code we email you.',
                'verification_required' => true,
                'email_hint' => DeviceVerification::emailHint($link->client->email),
                'device_scope' => DeviceVerification::scope($link->client),
                'coach_name' => $link->client->coach->displayName(),
            ], 403));
        }

        return $link;
    }

    /** Nutrition lives on the personal page only. */
    private function resolveHomeOrFail(Request $request, string $token): ClientLink
    {
        $link = $this->resolveOrFail($request, $token);
        abort_unless($link->purpose === LinkPurpose::Home, 404, 'This link is not valid.');

        return $link;
    }

    /**
     * "My plan": the client's goal and the targets the coach approved.
     * Coach notes are never included.
     */
    private function plan(Client $client): array
    {
        $target = $client->currentTarget()->withoutGlobalScopes()->first();

        $report = $this->sharedReport($client);

        return [
            'goal' => $client->goal,
            // The latest report the coach shared (download via GET .../report).
            'report' => $report ? [
                'period_from' => $report->period_from->toDateString(),
                'period_to' => $report->period_to->toDateString(),
            ] : null,
            'target' => $target ? [
                'calories' => $target->calories,
                'protein_g' => $target->protein_g,
                'carbs_g' => $target->carbs_g,
                'fat_g' => $target->fat_g,
                'since' => $target->approved_at->toDateString(),
            ] : null,
        ];
    }

    private function resolveHomeForDeviceCheck(string $token): ClientLink
    {
        $link = $this->links->resolve($token, LinkPurpose::Home) ?? abort(404, 'This link is not valid.');
        abort_unless($this->devices->required($link->client), 404, 'This link is not valid.');

        return $link;
    }

    /** Old intake links: always. Home links: only while the intake is on the to-do list. */
    private function canDoIntake(ClientLink $link): bool
    {
        return match ($link->purpose) {
            LinkPurpose::Intake => true,
            LinkPurpose::Home => $this->home->intakeIsDue($link->client),
            LinkPurpose::CheckIn => false,
        };
    }

    /**
     * The check-in a link works on: its own (old check-in links) or the one
     * currently waiting for the client (home links).
     */
    private function checkInFor(ClientLink $link, bool $required = true): ?CheckIn
    {
        $checkIn = match ($link->purpose) {
            LinkPurpose::CheckIn => CheckIn::withoutGlobalScopes()->find($link->check_in_id),
            LinkPurpose::Home => $this->home->openCheckIn($link->client),
            LinkPurpose::Intake => null,
        };

        if (! $checkIn && $required) {
            abort(409, "There's no check-in waiting right now.");
        }

        return $checkIn;
    }
}
