<x-mail::message>
# Hi {{ $client->firstName() }},

Here is your code to open your coaching page on this device:

<x-mail::panel>
<div style="font-size: 28px; font-weight: 700; letter-spacing: 6px; text-align: center;">{{ $code }}</div>
</x-mail::panel>

It works for {{ \App\Services\DeviceVerification::CODE_MINUTES }} minutes. If you didn't ask for it, you can ignore this email.

{{ $coach->displayName() }}
</x-mail::message>
