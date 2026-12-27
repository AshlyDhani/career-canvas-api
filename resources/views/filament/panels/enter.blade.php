{{--
    On a panel sign-in page: when this browser is already signed in on the
    public site, use that sign-in instead of asking for the password again.
    Tried once per token, so a token that no longer works shows the form.
--}}
<form id="jz-enter" method="POST" action="/panel/enter" hidden>
    <input type="hidden" name="token">
    <input type="hidden" name="panel" value="{{ $panel }}">
</form>
<script>
    (function () {
        try {
            var stored = JSON.parse(localStorage.getItem('jz.session') || 'null');
            if (!stored || !stored.token) return;
            if (sessionStorage.getItem('jz.enter.tried') === stored.token) return;
            sessionStorage.setItem('jz.enter.tried', stored.token);
            var form = document.getElementById('jz-enter');
            form.elements.token.value = stored.token;
            form.submit();
        } catch (e) { /* storage blocked: the form below still works */ }
    })();
</script>
