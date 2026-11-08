<x-mail::message>
# Hi {{ $client->firstName() }},

Welcome! Before we get started, please fill in a short intake form about your goals, history and preferences. It takes about 5 minutes and works on your phone.

<x-mail::button :url="$url">
Open my intake form
</x-mail::button>

This link is personal to you, so please don't share it. It stays valid for {{ \App\Services\ClientLinks::INTAKE_DAYS }} days.

Thanks,<br>
{{ $coach->displayName() }}
</x-mail::message>
