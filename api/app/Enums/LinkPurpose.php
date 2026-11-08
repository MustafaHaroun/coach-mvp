<?php

namespace App\Enums;

/** What a client link can be used for. A link only ever works for its own purpose. */
enum LinkPurpose: string
{
    case Intake = 'intake';
    case CheckIn = 'check_in';
}
