<x-mail::message>
{{ $invitedByName }} has added you to {{ $tenantName }} on {{ $appName }}.

@if ($accountIsNew)
Log in with this address ({{ $email }}). We'll email you a code to log in with.
@else
Log in as usual, then accept the invitation from your account menu.
@endif

<x-mail::button :url="$loginUrl">
Log in to {{ $appName }}
</x-mail::button>

If you weren't expecting this, you can ignore this email.
</x-mail::message>
