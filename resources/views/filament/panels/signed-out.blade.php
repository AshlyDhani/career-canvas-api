<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Signed out</title>
</head>
<body style="font-family: system-ui, sans-serif; color: #334155; text-align: center; padding-top: 20vh;">
    <p>You are signed out. <a href="/">Back to the site</a></p>
    <script>
        (function () {
            var home = function () { window.location.replace('/'); };
            try {
                var stored = JSON.parse(localStorage.getItem('jz.session') || 'null');
                localStorage.removeItem('jz.session');
                sessionStorage.removeItem('jz.enter.tried');
                if (stored && stored.token) {
                    // Retire the site's token on the server as well.
                    fetch('/api/auth/logout', { method: 'POST', headers: { Accept: 'application/json', Authorization: 'Bearer ' + stored.token } })
                        .then(home, home);
                    return;
                }
            } catch (e) { /* storage blocked: nothing to clear */ }
            home();
        })();
    </script>
</body>
</html>
