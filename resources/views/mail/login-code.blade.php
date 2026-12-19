<x-mail::message>
@if ($forPasswordReset)
Use this code to choose a new password for {{ $appName }}:
@elseif ($forSignup)
Use this code to create your {{ $appName }} account:
@else
Use this code to log in to {{ $appName }}:
@endif

<x-mail::panel>
<span style="font-size: 28px; letter-spacing: 6px; font-weight: bold;">{{ $code }}</span>
</x-mail::panel>

It works once, for {{ $minutes }} minutes. If you didn't ask for it, you can ignore this email.
</x-mail::message>
