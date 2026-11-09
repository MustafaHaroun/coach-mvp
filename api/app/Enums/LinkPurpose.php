<?php

namespace App\Enums;

/**
 * What a client link opens.
 *
 * Home is the client's personal page (to-do list, forms, plan). Every email
 * carries a fresh home link because only hashes are stored, but they all open
 * the same page. Intake and CheckIn are the older single-purpose links; ones
 * already sent keep working until they expire.
 */
enum LinkPurpose: string
{
    case Home = 'home';
    case Intake = 'intake';
    case CheckIn = 'check_in';
}
