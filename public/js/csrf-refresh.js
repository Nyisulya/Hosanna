/**
 * Keeps CSRF tokens fresh across browser Back/Forward navigation (bfcache),
 * long idle tabs, and mobile sleep/wake cycles so users never see 419 Page Expired.
 */
(function () {
    var REFRESH_INTERVAL_MS = 15 * 60 * 1000; // 15 minutes
    var lastRefresh = Date.now();

    function applyToken(token) {
        if (!token) return;

        var meta = document.querySelector('meta[name="csrf-token"]');
        if (meta) {
            meta.setAttribute('content', token);
        }

        var inputs = document.querySelectorAll('input[name="_token"]');
        for (var i = 0; i < inputs.length; i++) {
            inputs[i].value = token;
        }

        if (window.jQuery && window.jQuery.ajaxSetup) {
            window.jQuery.ajaxSetup({
                headers: { 'X-CSRF-TOKEN': token }
            });
        }
    }

    function refreshCsrfToken() {
        lastRefresh = Date.now();
        fetch('/csrf-token', {
            method: 'GET',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(function (res) {
                return res.ok ? res.json() : null;
            })
            .then(function (data) {
                if (data && data.token) {
                    applyToken(data.token);
                }
            })
            .catch(function () {
                // Ignore network errors while offline
            });
    }

    // Re-enable submit buttons & refresh CSRF when returning via Back button (bfcache)
    window.addEventListener('pageshow', function (event) {
        if (event.persisted || (performance && performance.navigation && performance.navigation.type === 2)) {
            refreshCsrfToken();
            var buttons = document.querySelectorAll('button[data-submitting="true"]');
            for (var i = 0; i < buttons.length; i++) {
                buttons[i].disabled = false;
                if (buttons[i].dataset.originalText) {
                    buttons[i].innerHTML = buttons[i].dataset.originalText;
                }
                delete buttons[i].dataset.submitting;
            }
        }
    });

    // Refresh token when user returns to an idle tab/phone screen
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible' && (Date.now() - lastRefresh) > 5 * 60 * 1000) {
            refreshCsrfToken();
        }
    });

    // Periodic keep-alive refresh while the page stays open
    setInterval(function () {
        if (document.visibilityState === 'visible') {
            refreshCsrfToken();
        }
    }, REFRESH_INTERVAL_MS);
})();
