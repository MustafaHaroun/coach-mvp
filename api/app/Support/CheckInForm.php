<?php

namespace App\Support;

use App\Models\Coach;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The check-in form a coach sends to clients: an ordered list of fields.
 *
 * Built-in fields (always in the list, can be switched off, except weight):
 *   weight      -> check_ins.weight_kg   (always on and required: charts, reports, alerts)
 *   adherence   -> check_ins.adherence   (1-10; the "low adherence" alert needs it)
 *   waist, hips, chest, arms, thighs -> check_ins.measurements[<id>_cm]
 *   photos      -> photos table, with front/side/back slots that can be renamed or switched off
 *   notes       -> check_ins.notes
 *
 * Custom fields (added by the coach, answers in check_ins.answers):
 *   number (with a unit label), scale (1-10), yes_no, choice, short_text, long_text
 *
 * Each check-in stores a copy of the form it was sent with (check_ins.form).
 */
class CheckInForm
{
    public const MEASUREMENTS = [
        'waist' => 'Waist',
        'hips' => 'Hips',
        'chest' => 'Chest',
        'arms' => 'Arms',
        'thighs' => 'Thighs',
    ];

    public const CUSTOM_TYPES = ['number', 'scale', 'yes_no', 'choice', 'short_text', 'long_text'];

    public const MAX_CUSTOM_FIELDS = 20;

    /** @return list<array> */
    public static function defaults(): array
    {
        $fields = [
            ['id' => 'weight', 'type' => 'weight', 'label' => 'Weight this morning', 'required' => true, 'enabled' => true],
            ['id' => 'adherence', 'type' => 'adherence', 'label' => 'How well did you stick to the plan this week?', 'required' => true, 'enabled' => true],
        ];

        foreach (self::MEASUREMENTS as $id => $label) {
            $fields[] = [
                'id' => $id, 'type' => 'measurement', 'label' => $label, 'required' => false,
                'enabled' => in_array($id, ['waist', 'hips'], true),
            ];
        }

        $fields[] = [
            'id' => 'photos', 'type' => 'photos', 'label' => 'Progress photos', 'required' => false, 'enabled' => true,
            'help' => 'Same spot, same light each week works best. Photos are private to your coach.',
            'poses' => [
                ['key' => 'front', 'label' => 'Front', 'enabled' => true],
                ['key' => 'side', 'label' => 'Side', 'enabled' => true],
                ['key' => 'back', 'label' => 'Back', 'enabled' => true],
            ],
        ];
        $fields[] = [
            'id' => 'notes', 'type' => 'notes', 'label' => 'Anything your coach should know?', 'required' => false, 'enabled' => true,
            'help' => 'Wins, struggles, sleep, stress, cravings…',
        ];

        return $fields;
    }

    public static function forCoach(Coach $coach): array
    {
        return $coach->check_in_form ? self::normalize($coach->check_in_form) : self::defaults();
    }

    /** The form a check-in was sent with (older check-ins have none: they used the defaults). */
    public static function ofCheckIn(?array $snapshot): array
    {
        return $snapshot ? self::normalize($snapshot) : self::defaults();
    }

    /**
     * Checks a form sent by the coach app and returns it in a clean, safe shape.
     * Built-in fields keep their fixed type and id; missing ones are put back
     * (switched off) so nothing the rest of the product relies on can disappear.
     *
     * @throws ValidationException
     */
    public static function normalize(array $fields): array
    {
        $defaults = collect(self::defaults())->keyBy('id');
        $seen = [];
        $out = [];
        $customCount = 0;
        $errors = [];

        foreach (array_values($fields) as $i => $field) {
            $id = is_array($field) ? (string) ($field['id'] ?? '') : '';
            if ($id === '' || isset($seen[$id])) {
                $errors["fields.$i.id"] = 'Each field needs a unique id.';

                continue;
            }
            $seen[$id] = true;

            if ($defaults->has($id)) {
                $out[] = self::normalizeBuiltIn($defaults[$id], $field, $i, $errors);

                continue;
            }

            if (! preg_match('/^c_[a-z0-9]{6,16}$/', $id)) {
                $errors["fields.$i.id"] = 'Unknown field.';

                continue;
            }
            if (++$customCount > self::MAX_CUSTOM_FIELDS) {
                $errors["fields.$i"] = 'You can add up to '.self::MAX_CUSTOM_FIELDS.' fields of your own.';

                continue;
            }
            $out[] = self::normalizeCustom($id, $field, $i, $errors);
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        // Put back any built-in field the list left out, switched off.
        foreach ($defaults as $id => $default) {
            if (! isset($seen[$id])) {
                $out[] = [...$default, 'enabled' => $id === 'weight'];
            }
        }

        return $out;
    }

    /** Laravel validation rules for a client's answers to this form. */
    public static function answerRules(array $form): array
    {
        $rules = [
            'weight_kg' => ['required', 'numeric', 'between:30,350'],
            'adherence' => ['prohibited'],
            'measurements' => ['nullable', 'array'],
            'notes' => ['prohibited'],
            'answers' => ['nullable', 'array'],
        ];

        foreach (self::enabled($form) as $field) {
            $presence = $field['required'] ? 'required' : 'nullable';

            match ($field['type']) {
                'adherence' => $rules['adherence'] = [$presence, 'integer', 'between:1,10'],
                'measurement' => $rules["measurements.{$field['id']}_cm"] = [$presence, 'numeric', 'between:10,250'],
                'notes' => $rules['notes'] = [$presence, 'string', 'max:2000'],
                'number' => $rules["answers.{$field['id']}"] = [$presence, 'numeric', 'between:-1000000,1000000'],
                'scale' => $rules["answers.{$field['id']}"] = [$presence, 'integer', 'between:1,10'],
                'yes_no' => $rules["answers.{$field['id']}"] = [$presence, 'boolean'],
                'choice' => $rules["answers.{$field['id']}"] = [$presence, 'string', Rule::in($field['options'])],
                'short_text' => $rules["answers.{$field['id']}"] = [$presence, 'string', 'max:200'],
                'long_text' => $rules["answers.{$field['id']}"] = [$presence, 'string', 'max:2000'],
                default => null, // weight is fixed above; photos are uploaded separately
            };
        }

        return $rules;
    }

    /** Friendly names in validation messages ("The Sleep quality field is required."). */
    public static function answerAttributes(array $form): array
    {
        $names = [];
        foreach (self::enabled($form) as $field) {
            $key = match ($field['type']) {
                'weight' => 'weight_kg',
                'adherence' => 'adherence',
                'measurement' => "measurements.{$field['id']}_cm",
                'notes' => 'notes',
                'photos' => null,
                default => "answers.{$field['id']}",
            };
            if ($key) {
                $names[$key] = $field['label'];
            }
        }

        return $names;
    }

    /** @return list<array> enabled fields only, in order */
    public static function enabled(array $form): array
    {
        return array_values(array_filter($form, fn (array $f) => $f['enabled']));
    }

    /** @return list<string> photo slots the client may upload, e.g. ['front', 'side'] */
    public static function enabledPoses(array $form): array
    {
        $photos = collect($form)->firstWhere('id', 'photos');
        if (! $photos || ! $photos['enabled']) {
            return [];
        }

        return collect($photos['poses'])->where('enabled', true)->pluck('key')->values()->all();
    }

    private static function normalizeBuiltIn(array $default, mixed $field, int $i, array &$errors): array
    {
        $out = $default;
        $out['label'] = self::label($field['label'] ?? $default['label'], "fields.$i.label", $errors);
        $out['enabled'] = (bool) ($field['enabled'] ?? $default['enabled']);
        $out['required'] = (bool) ($field['required'] ?? $default['required']);

        if (array_key_exists('help', $default)) { // only fields that have a hint by default
            $out['help'] = self::help($field['help'] ?? null, "fields.$i.help", $errors);
        }

        if ($default['id'] === 'weight') {
            $out['enabled'] = true;
            $out['required'] = true;
        }
        if ($default['id'] === 'photos') {
            $out['required'] = false; // photos are always optional for the client
            $out['poses'] = collect($default['poses'])->map(function (array $pose) use ($field, $i, &$errors) {
                $given = collect($field['poses'] ?? [])->firstWhere('key', $pose['key']) ?? [];

                return [
                    'key' => $pose['key'],
                    'label' => self::label($given['label'] ?? $pose['label'], "fields.$i.poses.{$pose['key']}", $errors, 30),
                    'enabled' => (bool) ($given['enabled'] ?? $pose['enabled']),
                ];
            })->all();
        }

        return $out;
    }

    private static function normalizeCustom(string $id, mixed $field, int $i, array &$errors): array
    {
        $type = $field['type'] ?? null;
        if (! in_array($type, self::CUSTOM_TYPES, true)) {
            $errors["fields.$i.type"] = 'Choose a field type.';

            return [];
        }

        $out = [
            'id' => $id,
            'type' => $type,
            'label' => self::label($field['label'] ?? '', "fields.$i.label", $errors),
            'help' => self::help($field['help'] ?? null, "fields.$i.help", $errors),
            'required' => (bool) ($field['required'] ?? false),
            'enabled' => true, // custom fields are removed, not switched off
        ];

        if ($type === 'number') {
            $unit = trim((string) ($field['unit'] ?? ''));
            if (Str::length($unit) > 15) {
                $errors["fields.$i.unit"] = 'Keep the unit short (15 characters max).';
            }
            $out['unit'] = $unit;
        }

        if ($type === 'choice') {
            $options = collect($field['options'] ?? [])
                ->map(fn ($o) => trim((string) $o))
                ->filter()
                ->unique()
                ->values();
            if ($options->count() < 2 || $options->count() > 8) {
                $errors["fields.$i.options"] = '"'.$out['label'].'" needs between 2 and 8 options.';
            }
            if ($options->contains(fn ($o) => Str::length($o) > 40)) {
                $errors["fields.$i.options"] = 'Keep each option short (40 characters max).';
            }
            $out['options'] = $options->all();
        }

        return $out;
    }

    private static function label(mixed $value, string $key, array &$errors, int $max = 120): string
    {
        $label = trim((string) $value);
        if ($label === '') {
            $errors[$key] = 'Every field needs a question or label.';
        } elseif (Str::length($label) > $max) {
            $errors[$key] = "Keep labels under {$max} characters.";
        }

        return $label;
    }

    private static function help(mixed $value, string $key, array &$errors): ?string
    {
        $help = trim((string) $value);
        if (Str::length($help) > 200) {
            $errors[$key] = 'Keep the hint under 200 characters.';
        }

        return $help === '' ? null : $help;
    }
}
