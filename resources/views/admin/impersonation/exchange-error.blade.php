<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Organizer access unavailable · CueBoard</title>
</head>
<body>
<script>
if (window.opener) {
    window.opener.postMessage({
        type: 'cuearena-admin-impersonation-error',
        status: Number(@json($status))
    }, window.location.origin);
}
</script>
</body>
</html>
