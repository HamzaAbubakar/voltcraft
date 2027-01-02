<style>
    #vc-universal-loader {
        position: fixed;
        inset: 0;
        z-index: 9999;
        display: flex;
        align-items: center;
        justify-content: center;
        background: rgba(3, 7, 18, 0.35);
        backdrop-filter: blur(1.5px);
        opacity: 0;
        visibility: hidden;
        pointer-events: none;
        transition: opacity 0.16s ease, visibility 0.16s ease;
    }

    #vc-universal-loader.is-active {
        opacity: 1;
        visibility: visible;
        pointer-events: auto;
    }

    #vc-universal-loader-bar {
        position: fixed;
        top: max(env(safe-area-inset-top, 0px), var(--inset-top, 0px));
        left: 0;
        right: 0;
        height: 2.5px;
        z-index: 10000;
        overflow: hidden;
        background: rgba(245, 158, 11, 0.15);
        opacity: 0;
        pointer-events: none;
        transition: opacity 0.15s ease;
    }

    #vc-universal-loader-bar.is-active {
        opacity: 1;
    }

    #vc-universal-loader-bar::before {
        content: '';
        position: absolute;
        inset: 0 auto 0 -40%;
        width: 40%;
        background: linear-gradient(90deg, transparent, #f59e0b, #fcd34d, transparent);
        animation: vc-loader-slide 1.05s ease-in-out infinite;
    }

    .vc-universal-spinner {
        width: 34px;
        height: 34px;
        border-radius: 9999px;
        border: 2.5px solid rgba(245, 158, 11, 0.22);
        border-top-color: #f59e0b;
        animation: vc-loader-spin 0.65s linear infinite;
        box-shadow: 0 0 18px rgba(245, 158, 11, 0.18);
    }

    @keyframes vc-loader-spin {
        to { transform: rotate(360deg); }
    }

    @keyframes vc-loader-slide {
        0% { transform: translateX(0); }
        100% { transform: translateX(350%); }
    }

    @media (prefers-reduced-motion: reduce) {
        .vc-universal-spinner {
            animation-duration: 1.4s;
        }
        #vc-universal-loader-bar::before {
            animation-duration: 2s;
        }
    }
</style>

<div id="vc-universal-loader-bar" aria-hidden="true"></div>
<div id="vc-universal-loader" role="status" aria-live="polite" aria-hidden="true">
    <div class="vc-universal-spinner"></div>
    <span class="sr-only">Loading...</span>
</div>

<script>
    (() => {
        if (window.VoltcraftLoader) {
            return;
        }

        const overlay = document.getElementById('vc-universal-loader');
        const bar = document.getElementById('vc-universal-loader-bar');
        if (!overlay || !bar) {
            return;
        }

        let safetyTimer = null;
        const DOWNLOAD_PATH_PATTERN = /\/(export|download-db|download-apk|backups\/[^/]+)(\?|$)/i;

        const hide = () => {
            if (safetyTimer) {
                clearTimeout(safetyTimer);
                safetyTimer = null;
            }
            overlay.classList.remove('is-active');
            bar.classList.remove('is-active');
            overlay.setAttribute('aria-hidden', 'true');
        };

        const show = () => {
            overlay.classList.add('is-active');
            bar.classList.add('is-active');
            overlay.setAttribute('aria-hidden', 'false');

            if (safetyTimer) {
                clearTimeout(safetyTimer);
            }
            safetyTimer = setTimeout(hide, 12000);
        };

        const shouldIgnoreUrl = (rawHref) => {
            if (!rawHref) {
                return true;
            }
            const trimmed = rawHref.trim();
            if (
                trimmed === '' ||
                trimmed.startsWith('#') ||
                /^(javascript|mailto|tel|sms|blob|data):/i.test(trimmed)
            ) {
                return true;
            }
            try {
                const parsed = new URL(trimmed, window.location.href);
                if (
                    parsed.origin === window.location.origin &&
                    parsed.pathname === window.location.pathname &&
                    parsed.search === window.location.search &&
                    parsed.hash !== ''
                ) {
                    return true;
                }
                if (DOWNLOAD_PATH_PATTERN.test(parsed.pathname)) {
                    return true;
                }
            } catch (_) {
                return false;
            }
            return false;
        };

        document.addEventListener('click', (event) => {
            if (
                event.defaultPrevented ||
                event.button !== 0 ||
                event.metaKey ||
                event.ctrlKey ||
                event.shiftKey ||
                event.altKey
            ) {
                return;
            }

            const target = event.target;
            if (!(target instanceof Element)) {
                return;
            }

            const link = target.closest('a[href]');
            if (!(link instanceof HTMLAnchorElement)) {
                return;
            }

            if (
                link.hasAttribute('download') ||
                link.hasAttribute('data-no-loader') ||
                (link.target && link.target !== '_self')
            ) {
                return;
            }

            if (shouldIgnoreUrl(link.getAttribute('href'))) {
                return;
            }

            show();
        });

        document.addEventListener('submit', (event) => {
            const form = event.target;
            if (!(form instanceof HTMLFormElement)) {
                return;
            }

            if (
                event.defaultPrevented ||
                form.hasAttribute('data-no-loader') ||
                (form.target && form.target !== '_self')
            ) {
                return;
            }

            const action = form.getAttribute('action') || '';
            if (action && DOWNLOAD_PATH_PATTERN.test(action)) {
                return;
            }

            show();
        });

        window.addEventListener('pageshow', hide);
        window.addEventListener('load', hide);
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                hide();
            }
        });

        window.VoltcraftLoader = { show, hide };
    })();
</script>
