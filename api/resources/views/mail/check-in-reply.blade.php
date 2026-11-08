<x-mail::message>
# Hi {{ $checkIn->client->firstName() }},

Here is my feedback on your check-in from {{ $checkIn->due_date->format('j F') }}:

<x-mail::panel>
{{ $checkIn->coach_reply }}
</x-mail::panel>

You can reply to this email if you have any questions.

{{ $coach->displayName() }}
</x-mail::message>
