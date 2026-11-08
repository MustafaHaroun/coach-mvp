<x-mail::message>
# Data deletion request

Your client **{{ $client->name }}** asked for their data to be deleted.

Please review the request and delete the client from their profile page. Deleting a client permanently removes all of their data, including photos.

<x-mail::button :url="$url">
Open client profile
</x-mail::button>
</x-mail::message>
