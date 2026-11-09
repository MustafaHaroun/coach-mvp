<x-mail::message>
# Hi {{ $client->firstName() }},

I've updated your daily targets. You'll find them under "My plan" on your coaching page.

<x-mail::button :url="$url">
See my plan
</x-mail::button>

This link is personal to you, so please don't share it.

{{ $coach->displayName() }}
</x-mail::message>
