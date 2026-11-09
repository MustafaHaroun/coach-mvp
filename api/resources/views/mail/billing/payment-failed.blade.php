<x-mail::message>
# Hi {{ $coach->name }},

We couldn't take your latest payment. Stripe will try again over the next few days. To avoid any interruption, please check your card.

<x-mail::button :url="$billingUrl()">
Update payment method
</x-mail::button>

Everything keeps working for {{ $graceDays }} days. After that your account is paused until the payment goes through.
</x-mail::message>
