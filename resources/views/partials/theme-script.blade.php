{{-- Runs in <head> before the page paints, so there is no flash of the wrong theme. Same rules as resources/js/Theme.js
     (tests/Js/Theme.test.js runs this file and that one side by side). No stored choice means dark. --}}
<script>
    (function () {
        var stored = null;
        try { stored = localStorage.getItem('theme'); } catch (e) {}
        var isDark = stored === 'light' ? false
            : stored === 'system' ? window.matchMedia('(prefers-color-scheme: dark)').matches
            : true;
        document.documentElement.classList.toggle('dark', isDark);
    })();
</script>
