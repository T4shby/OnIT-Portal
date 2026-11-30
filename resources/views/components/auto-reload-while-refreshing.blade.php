@props([
    'enabled' => false,
    'seconds' => 8,
    'maxAttempts' => 30,
])

@if($enabled)
    <p class="portal-body-muted text-xs mt-1" data-auto-reload-notice>
        Updating automatically every {{ (int) $seconds }} seconds…
    </p>
    <script>
        (function () {
            var seconds = {{ (int) $seconds }};
            var maxAttempts = {{ (int) $maxAttempts }};
            var key = 'auto_reload_attempts:' + window.location.pathname;
            var attempts = 0;
            try {
                attempts = parseInt(sessionStorage.getItem(key) || '0', 10) || 0;
            } catch (e) {
                console.error('Auto-reload disabled: sessionStorage unavailable', e);
                return;
            }
            if (attempts >= maxAttempts) {
                return;
            }
            setTimeout(function () {
                try {
                    sessionStorage.setItem(key, String(attempts + 1));
                } catch (e) {
                    console.error('Auto-reload aborted: cannot persist attempt counter', e);
                    return;
                }
                window.location.reload();
            }, seconds * 1000);
        })();
    </script>
@else
    <script>
        try {
            sessionStorage.removeItem('auto_reload_attempts:' + window.location.pathname);
        } catch (e) {
            console.error('Failed to clear auto-reload attempt counter', e);
        }
    </script>
@endif
