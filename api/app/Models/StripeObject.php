<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** IDs of Stripe objects created from our config (product, prices, portal configuration). */
class StripeObject extends Model
{
    protected $fillable = ['key', 'stripe_id', 'fingerprint'];
}
