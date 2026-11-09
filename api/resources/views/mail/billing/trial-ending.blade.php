<x-mail::message>
# Hi {{ $coach->name }},

Your free trial ends **{{ $endsAt->format('l j F') }}**. To keep coaching without interruption, add a payment method. Your clients and data stay exactly as they are.

<x-mail::button :url="$billingUrl()">
Choose a plan
</x-mail::button>

If you don't add one, your account pauses: you can still see everything, but check-ins and client pages stop. Your data is kept for {{ config('billing.retention_days') }} days.
</x-mail::message>
