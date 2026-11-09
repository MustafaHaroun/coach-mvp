<x-mail::message>
# Hi {{ $checkIn->client->firstName() }},

@if ($isReminder)
Just a reminder: your weekly check-in hasn't been filled in yet. It only takes a couple of minutes.
@else
It's check-in day! Your weekly check-in is waiting on your to-do list.
@endif

<x-mail::button :url="$url">
Open my coaching page
</x-mail::button>

This link is personal to you, so please don't share it.

Thanks,<br>
{{ $coach->displayName() }}
</x-mail::message>
