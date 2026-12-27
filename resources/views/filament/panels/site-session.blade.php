{{--
    On every signed-in panel page: make sure the public site knows this visitor
    too (it keeps its own API token in localStorage), so the CV builder and job
    applications do not ask them to sign in again.
--}}
<script>
    (function () {
        try {
            var key = 'jz.session';
            var email = @json($email);
            var stored = null;
            try { stored = JSON.parse(localStorage.getItem(key) || 'null'); } catch (e) { /* corrupt: replace it */ }
            if (stored && stored.token && stored.user && stored.user.email === email) return;

            fetch('/panel/site-session', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) },
            })
                .then(function (response) { return response.ok ? response.json() : null; })
                .then(function (body) {
                    if (body && body.token) localStorage.setItem(key, JSON.stringify({ token: body.token, user: body.user }));
                })
                .catch(function () { /* offline: tried again on the next page */ });
        } catch (e) { /* storage blocked */ }
    })();
</script>
