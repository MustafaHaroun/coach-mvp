<?php

namespace App\Support;

use App\Models\Coach;

/**
 * Consent text shown on the intake form. The client pages get it from the
 * API, and the version the client agreed to is stored with their answers.
 *
 * DRAFT: have this reviewed by a lawyer before launch. When the wording
 * changes, bump VERSION.
 */
class Consent
{
    public const VERSION = '2026-11-draft';

    /** @return list<string> paragraphs */
    public static function paragraphs(Coach $coach): array
    {
        $coachName = $coach->displayName();

        return [
            "{$coachName} uses this service to manage your coaching. The information you share here, including health details, body measurements and progress photos, is stored so that {$coachName} can coach you.",
            "Only {$coachName} can see your information. It is stored encrypted on secure servers, photos are kept private and never made public, and it is never sold or used for advertising.",
            'You can ask for all of your data to be deleted at any time using the "Delete my data" link at the bottom of every page. Your coach will then permanently delete it, including photos.',
            'This is not medical advice. If you have a medical condition, are pregnant, or take medication, please check with your doctor before changing your diet.',
        ];
    }
}
