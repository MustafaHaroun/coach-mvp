<x-mail::message>
# Hi {{ $client->firstName() }},

This is your personal coaching page. Everything is in one place: your check-ins, forms to fill in and, soon, your plan.

<x-mail::button :url="$url">
Open my coaching page
</x-mail::button>

**Tip:** bookmark it, or use "Add to Home Screen" on your phone, so it's one tap away. Any link in emails from me opens the same page.

This link is personal to you, so please don't share it.

{{ $coach->displayName() }}
</x-mail::message>
