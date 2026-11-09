<x-mail::message>
{{ $body }}

<x-mail::button :url="$url">
Open my coaching page
</x-mail::button>

{{ $coach->displayName() }}
</x-mail::message>
