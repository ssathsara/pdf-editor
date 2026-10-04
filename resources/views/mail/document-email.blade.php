<x-mail::message>
**{{ $sender->name }}** ({{ $sender->email }}) sent you “{{ $document->title }}”.

@if ($body)
{{ $body }}
@endif

@if ($linkUrl)
<x-mail::button :url="$linkUrl">
Open document
</x-mail::button>
@endif

@if ($attachmentPath)
The PDF is attached to this email.
@endif

Sent with {{ config('app.name') }}
</x-mail::message>
