<x-mail::message>
# Hi {{ $checkIn->client->firstName() }},

@if ($isReminder)
Just a reminder: your weekly check-in hasn't been filled in yet. It only takes a couple of minutes.
@else
It's check-in day! Please share your weight, how the week went and, if you like, your progress photos.
@endif

<x-mail::button :url="$url">
Open my check-in
</x-mail::button>

This link is personal to you, so please don't share it.

Thanks,<br>
{{ $coach->displayName() }}
</x-mail::message>
