<x-mail::message>
# Hi {{ $coach->name }},

Your account has been paused, and on **{{ $deletesAt->format('l j F') }}** it will be deleted for good, including all client data and photos.

To keep it, choose a plan before then:

<x-mail::button :url="$billingUrl()">
Keep my account
</x-mail::button>

If you'd rather leave, you don't need to do anything.
</x-mail::message>
