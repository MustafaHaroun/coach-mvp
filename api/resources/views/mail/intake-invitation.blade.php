<x-mail::message>
# Hi {{ $client->firstName() }},

Welcome! Before we get started, please fill in a short intake form about your goals, history and preferences. It takes about 5 minutes and works on your phone.

<x-mail::button :url="$url">
Open my coaching page
</x-mail::button>

You'll find the intake form at the top of your to-do list. **Tip:** bookmark the page or add it to your home screen. Your check-ins will appear there too.

This link is personal to you, so please don't share it.

Thanks,<br>
{{ $coach->displayName() }}
</x-mail::message>
