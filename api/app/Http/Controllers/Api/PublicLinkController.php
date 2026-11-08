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
use App\Models\ClientLink;
use App\Models\DeletionRequest;
use App\Models\IntakeResponse;
use App\Services\ClientLinks;
use App\Services\NutritionFormula;
use App\Services\PhotoStorage;
use App\Support\CheckInForm;
use App\Support\Consent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

/**
 * Endpoints for the client pages. No login: the link token in the URL is the
 * only credential, and it works only for its own client and purpose.
 *
 * These routes run without the session/cookie middleware (see routes/api.php),
 * so no coach is ever "logged in" here and nothing is scoped by a session.
 * Unknown, expired and revoked links all get the same 404.
 */
class PublicLinkController extends Controller
{
    public function __construct(private ClientLinks $links) {}

    public function show(string $token): JsonResponse
    {
        $link = $this->resolveOrFail($token);
        $client = $link->client;
        $coach = $client->coach;

        $data = [
            'purpose' => $link->purpose,
            'coach_name' => $coach->displayName(),
            'client_first_name' => $client->firstName(),
            'unit_system' => $coach->unit_system,
            'deletion_requested' => $client->deletionRequests()->withoutGlobalScopes()->whereNull('dismissed_at')->exists(),
        ];

        if ($link->purpose === LinkPurpose::Intake) {
            $data['intake'] = [
                'goal' => $client->goal,
                'consent' => ['version' => Consent::VERSION, 'paragraphs' => Consent::paragraphs($coach)],
            ];
        }

        if ($link->purpose === LinkPurpose::CheckIn) {
            $checkIn = $this->checkInFor($link);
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
        $link = $this->resolveOrFail($token, LinkPurpose::Intake);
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
            'answers' => ['required', 'array'],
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
                'answers' => array_filter($data['answers'], fn ($v) => $v !== null && $v !== ''),
                'weight_kg' => $data['weight_kg'],
                'measurements' => array_filter($data['measurements'] ?? [], fn ($v) => $v !== null),
                'suggestion' => $suggestion,
                'consent_version' => $data['consent_version'],
                'consented_at' => now(),
            ]);
            $intake->coach_id = $client->coach_id;
            $intake->save();

            // The form is done: this link (and any older intake link) stops working.
            $this->links->revoke($client, LinkPurpose::Intake);
        });

        // Nothing about the suggestion is returned: the coach approves it first.
        return response()->json(['message' => 'Thanks! Your coach will be in touch.'], 201);
    }

    public function uploadPhoto(Request $request, string $token, PhotoStorage $photos): JsonResponse
    {
        $link = $this->resolveOrFail($token, LinkPurpose::CheckIn);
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
        $link = $this->resolveOrFail($token, LinkPurpose::CheckIn);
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

            $this->links->revoke($link->client, LinkPurpose::CheckIn, $checkIn);
        });

        return response()->json(['message' => 'Check-in sent. Thank you!'], 201);
    }

    /** Any valid link can be used to ask for deletion. The coach is notified and confirms. */
    public function requestDeletion(string $token): JsonResponse
    {
        $link = $this->resolveOrFail($token);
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

    private function resolveOrFail(string $token, ?LinkPurpose $purpose = null): ClientLink
    {
        return $this->links->resolve($token, $purpose) ?? abort(404, 'This link is not valid.');
    }

    private function checkInFor(ClientLink $link): CheckIn
    {
        return CheckIn::withoutGlobalScopes()->findOrFail($link->check_in_id);
    }
}
