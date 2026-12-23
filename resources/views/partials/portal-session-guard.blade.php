<meta name="portal-session-check" content="{{ route('staff.session.check') }}">
<meta name="portal-session-marker" content="{{ hash('sha256', session()->token()) }}">
<meta name="portal-session-login" content="{{ route('login.form') }}">
<style>
    html.portal-session-verifying body { visibility: hidden !important; }
    html.portal-session-verifying #portal-session-guard[open] {
        visibility: visible !important;
        position: fixed;
        inset: 0;
        width: 100%;
        height: 100%;
        max-width: none;
        max-height: none;
        margin: 0;
        border: 0;
        box-sizing: border-box;
        display: grid;
        place-content: center;
        gap: 1rem;
        padding: 1rem;
        background: #fff;
        color: #172b4d;
        text-align: center;
        font: 1rem sans-serif;
    }
</style>
@vite('resources/js/portal-session.js')
