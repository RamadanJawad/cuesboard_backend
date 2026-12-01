<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Organizer handoff · CueBoard</title>
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
</head>
<body>
<main class="handoff-page">
    <section class="panel handoff-panel" aria-labelledby="handoffTitle">
        <div class="handoff-mark">@include('admin.overview._icon', ['name' => 'shield'])</div>
        <div class="panel-header">
            <div><div class="eyebrow">Secure workspace access</div><h1 id="handoffTitle">Open Organizer workspace</h1></div>
            <span class="badge badge-gold">Expires in 2 minutes</span>
        </div>
        <div class="panel-body">
            <p class="handoff-lead">You are entering Organizer mode for <strong>{{ $organizer->name }}</strong>.</p>
            <p class="handoff-copy">Your Admin session stays open. The Organizer workspace will open as {{ $organizer->name }} and use that Organizer’s existing access and records. You can exit Organizer Mode at any time or revoke access from the Admin dashboard.</p>
            <div class="handoff-actions">
                <button class="btn btn-primary" id="startHandoff" type="button">@include('admin.overview._icon', ['name' => 'log-in']) Continue to Organizer Dashboard</button>
                <a class="btn" href="{{ route('admin.competitions.index') }}">Cancel</a>
            </div>
            <p id="handoffStatus" class="secondary" role="status" aria-live="polite">Choose Continue to open the Organizer workspace securely.</p>
            <form id="retryHandoff" method="POST" action="{{ route('admin.organizers.impersonate', $organizer) }}" hidden>
                @csrf
                <button class="btn btn-primary" type="submit">Start a new handoff</button>
            </form>
        </div>
    </section>
</main>
<form id="exchangeForm" method="POST" action="{{ route('admin.impersonation.exchange') }}" hidden>
    @csrf
    <input type="hidden" name="code" id="exchangeCode">
</form>
<script>
(() => {
    const frontendUrl = @json($frontendUrl.'/admin-handoff');
    const frontendOrigin = @json($frontendOrigin);
    const adminOrigin = @json($adminOrigin);
    const expectedOrganizerId = String(@json($organizer->id));
    const expiresAt = @json($handoff->expires_at->toISOString());
    const exchangeCode = @json($code);
    const form = document.getElementById('exchangeForm');
    const startButton = document.getElementById('startHandoff');
    const status = document.getElementById('handoffStatus');
    const retryForm = document.getElementById('retryHandoff');
    const acknowledgementTimeoutMs = 60000;
    let organizerWindow = null;
    let exchangeWindow = null;
    let relayTimer = null;
    let timeoutTimer = null;
    let expiryTimer = null;
    let relayMessage = null;
    let completed = false;

    function setFailure(message) {
        if (completed) return;
        status.textContent = message;
        retryForm.hidden = false;
        startButton.disabled = true;
    }

    function stopRelay() {
        if (relayTimer) clearInterval(relayTimer);
        relayTimer = null;
    }

    function finishSuccess() {
        if (completed) return;
        completed = true;
        stopRelay();
        clearTimeout(timeoutTimer);
        clearTimeout(expiryTimer);
        window.removeEventListener('message', receiveMessage);
        startButton.disabled = true;
        retryForm.hidden = true;
        status.textContent = 'Organizer Dashboard connected successfully. You can continue in the Organizer tab.';
    }

    function relayToken() {
        if (!relayMessage || !organizerWindow || organizerWindow.closed || completed) return;
        organizerWindow.postMessage(relayMessage, frontendOrigin);
    }

    function receiveMessage(event) {
        if (completed) return;

        if (event.data?.type === 'cuearena-admin-impersonation-token') {
            if (event.source !== exchangeWindow || event.origin !== adminOrigin) return;
            if (typeof event.data.token !== 'string' || !event.data.token || String(event.data.organizerId) !== expectedOrganizerId) {
                stopRelay();
                setFailure('The secure exchange returned an invalid Organizer identity. Start a new handoff.');
                return;
            }
            relayMessage = event.data;
            organizerWindow = exchangeWindow;
            organizerWindow.location.href = frontendUrl;
            status.textContent = 'Waiting for Vue to verify the Organizer and load the Dashboard…';
            relayToken();
            relayTimer = setInterval(relayToken, 500);
            return;
        }

        if (event.data?.type === 'cuearena-admin-impersonation-error') {
            if (event.source !== exchangeWindow || event.origin !== adminOrigin) return;
            stopRelay();
            relayMessage = { type: 'cuearena-admin-impersonation-error', status: Number(event.data.status) };
            organizerWindow = exchangeWindow;
            if (organizerWindow && !organizerWindow.closed) organizerWindow.location.href = frontendUrl;
            relayToken();
            relayTimer = setInterval(relayToken, 500);
            const messages = {
                403: 'This Organizer account is blocked or no longer eligible for access.',
                410: 'This handoff expired or was already used. Start a new handoff.',
                422: 'The handoff request was invalid. Start a new handoff.',
            };
            setFailure(messages[Number(event.data.status)] || 'The secure exchange could not be completed. Start a new handoff.');
            return;
        }

        if (event.data?.type === 'cuearena-admin-impersonation-success') {
            if (event.source !== organizerWindow || event.origin !== frontendOrigin) return;
            if (String(event.data.organizerId) !== expectedOrganizerId) {
                stopRelay();
                setFailure('The Organizer Dashboard confirmed a different Organizer. Start a new handoff.');
                return;
            }
            finishSuccess();
        }
    }

    startButton.addEventListener('click', () => {
        if (startButton.disabled || completed) return;
        startButton.disabled = true;
        status.textContent = 'Opening the Organizer Dashboard…';

        const attempt = crypto.randomUUID();
        const organizerWindowName = `cuearenaOrganizer-${attempt}`;
        exchangeWindow = window.open('about:blank', organizerWindowName);
        if (!exchangeWindow) {
            setFailure('The Organizer tab was blocked by the browser. Allow pop-ups, then start a new handoff.');
            return;
        }

        form.target = organizerWindowName;
        window.addEventListener('message', receiveMessage);
        status.textContent = 'Opening a secure connection to the Organizer Dashboard…';
        document.getElementById('exchangeCode').value = exchangeCode;
        form.submit();
        document.getElementById('exchangeCode').value = '';

        timeoutTimer = setTimeout(() => {
            setFailure('The Dashboard did not confirm the connection in time. The temporary session was not revoked; check the Organizer tab before retrying.');
        }, Math.min(acknowledgementTimeoutMs, Math.max(0, Date.parse(expiresAt) - Date.now())));
        expiryTimer = setTimeout(() => {
            stopRelay();
            window.removeEventListener('message', receiveMessage);
        }, Math.max(0, Date.parse(expiresAt) - Date.now()));
    });
})();
</script>
</body>
</html>
