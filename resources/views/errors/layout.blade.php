@php
    $code = (string) ($code ?? (isset($exception) ? $exception->getStatusCode() : '500'));
    $hasZeroCenter = strlen($code) === 3 && $code[1] === '0';
    $homeUrl = '/';
    try {
        $homeUrl = url('/');
    } catch (\Throwable) {
        $homeUrl = '/';
    }
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', $code.' - Terjadi Kesalahan') | TRIVOHUB</title>
    <style>
        *, *::before, *::after {
            box-sizing: border-box;
        }

        :root {
            --bg-top: #07263d;
            --bg-bottom: #041b2d;
            --ink: #ffffff;
            --ink-muted: #9eb3c4;
            --spider-code: #7c93a6;
            --btn-bg: rgba(255, 255, 255, 0.1);
            --btn-border: rgba(255, 255, 255, 0.24);
            --btn-primary-bg: #ffffff;
            --btn-primary-ink: #062338;
        }

        html, body {
            margin: 0;
            padding: 0;
            min-height: 100%;
            background: radial-gradient(circle at 50% 42%, #0a304c 0%, var(--bg-top) 48%, var(--bg-bottom) 100%);
            color: var(--ink);
            font-family: "Plus Jakarta Sans", "Inter", system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            -webkit-font-smoothing: antialiased;
        }

        .error-page {
            position: relative;
            min-height: 100svh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: clamp(195px, 31vh, 265px) 1.25rem 3rem;
            text-align: center;
            overflow: hidden;
        }

        .spider-rig {
            position: absolute;
            top: 0;
            left: 50%;
            transform: translateX(-50%);
            width: 140px;
            height: clamp(185px, 29vh, 255px);
            overflow: hidden;
            pointer-events: none;
            user-select: none;
        }

        .spider-drop {
            display: flex;
            flex-direction: column;
            align-items: center;
            will-change: transform;
            animation: spider-climb 5.6s ease-in-out infinite;
        }

        .spider-thread {
            width: 2px;
            height: 220px;
            background: linear-gradient(180deg, rgba(255, 255, 255, 0.72) 0%, rgba(255, 255, 255, 0.96) 100%);
            margin-bottom: -3px;
        }

        .spider-body-wrap {
            display: flex;
            flex-direction: column;
            align-items: center;
            transform-origin: 50% 0%;
            animation: spider-sway 5.6s ease-in-out infinite;
        }

        .spider-svg {
            width: 58px;
            height: 70px;
            display: block;
            filter: drop-shadow(0 6px 14px rgba(0, 0, 0, 0.28));
        }

        .spider-legs-outer {
            transform-origin: 50px 56px;
            animation: spider-leg-flex 1.4s ease-in-out infinite alternate;
        }

        .spider-code {
            margin-top: 2px;
            font-size: 1.55rem;
            font-weight: 800;
            letter-spacing: 0.06em;
            line-height: 1;
            color: var(--spider-code);
        }

        .error-content {
            position: relative;
            z-index: 2;
            max-width: 34rem;
            width: 100%;
        }

        .error-hero {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: clamp(0.65rem, 2.8vw, 1.35rem);
            margin-bottom: 1.4rem;
            font-weight: 900;
            line-height: 0.92;
            letter-spacing: 0.02em;
            color: var(--ink);
            user-select: none;
        }

        .error-digit {
            font-size: clamp(4.75rem, 16vw, 8.75rem);
            font-weight: 900;
            text-shadow: 0 12px 30px rgba(0, 0, 0, 0.25);
        }

        .error-gear {
            width: clamp(4.2rem, 13.5vw, 7.6rem);
            height: clamp(4.2rem, 13.5vw, 7.6rem);
            flex-shrink: 0;
            animation: gear-spin 12s linear infinite;
            filter: drop-shadow(0 12px 26px rgba(0, 0, 0, 0.25));
        }

        .error-gear-small {
            width: clamp(3rem, 9vw, 4.75rem);
            height: clamp(3rem, 9vw, 4.75rem);
        }

        .error-headline {
            margin: 0 0 0.75rem;
            font-size: clamp(0.95rem, 2.4vw, 1.25rem);
            font-weight: 600;
            letter-spacing: 0.14em;
            text-transform: uppercase;
            color: var(--ink);
        }

        .error-description {
            margin: 0 auto 1.85rem;
            max-width: 28rem;
            font-size: 0.9375rem;
            line-height: 1.6;
            color: var(--ink-muted);
        }

        .error-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: center;
            gap: 0.75rem;
        }

        .error-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 2.65rem;
            padding: 0.625rem 1.25rem;
            border-radius: 9999px;
            font-size: 0.875rem;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid var(--btn-border);
            background: var(--btn-bg);
            color: var(--ink);
            transition: transform 150ms ease, background-color 150ms ease, border-color 150ms ease;
        }

        .error-btn:hover {
            transform: translateY(-1px);
            background: rgba(255, 255, 255, 0.16);
            border-color: rgba(255, 255, 255, 0.4);
        }

        .error-btn-primary {
            background: var(--btn-primary-bg);
            color: var(--btn-primary-ink);
            border-color: var(--btn-primary-bg);
        }

        .error-btn-primary:hover {
            background: #e9f2f9;
            border-color: #e9f2f9;
        }

        @keyframes spider-climb {
            0% {
                transform: translateY(-172px);
            }
            22% {
                transform: translateY(-112px);
            }
            42% {
                transform: translateY(-76px);
            }
            56% {
                transform: translateY(-76px);
            }
            76% {
                transform: translateY(-136px);
            }
            90% {
                transform: translateY(-172px);
            }
            100% {
                transform: translateY(-172px);
            }
        }

        @keyframes spider-sway {
            0%, 100% {
                transform: rotate(0deg);
            }
            25% {
                transform: rotate(2.4deg);
            }
            55% {
                transform: rotate(-2.2deg);
            }
            80% {
                transform: rotate(1.6deg);
            }
        }

        @keyframes spider-leg-flex {
            0% {
                transform: scaleX(1) scaleY(1);
            }
            100% {
                transform: scaleX(0.95) scaleY(1.03);
            }
        }

        @keyframes gear-spin {
            from {
                transform: rotate(0deg);
            }
            to {
                transform: rotate(360deg);
            }
        }

        @media (max-width: 480px) {
            .error-page {
                padding-top: 190px;
            }

            .spider-rig {
                height: 185px;
            }

            .spider-svg {
                width: 48px;
                height: 58px;
            }

            .spider-code {
                font-size: 1.25rem;
            }

            .error-actions {
                flex-direction: column;
                width: 100%;
            }

            .error-btn {
                width: 100%;
                max-width: 18rem;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .spider-drop {
                animation: none;
                transform: translateY(-96px);
            }

            .spider-body-wrap,
            .spider-legs-outer,
            .error-gear {
                animation: none;
            }
        }
    </style>
</head>
<body>
    <main class="error-page">
        <div class="spider-rig" aria-hidden="true">
            <div class="spider-drop">
                <div class="spider-thread"></div>
                <div class="spider-body-wrap">
                    <svg class="spider-svg" viewBox="0 0 100 120" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <g class="spider-legs-outer" stroke="#FFFFFF" stroke-width="4.4" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M44 50 C31 39 25 22 30 9" />
                            <path d="M41 56 C23 50 15 36 18 22" />
                            <path d="M41 64 C21 67 16 83 25 97" />
                            <path d="M44 71 C31 82 28 99 35 110" />

                            <path d="M56 50 C69 39 75 22 70 9" />
                            <path d="M59 56 C77 50 85 36 82 22" />
                            <path d="M59 64 C79 67 84 83 75 97" />
                            <path d="M56 71 C69 82 72 99 65 110" />
                        </g>
                        <ellipse cx="50" cy="41" rx="11.5" ry="15.5" fill="#FFFFFF" />
                        <circle cx="50" cy="64" r="7.5" fill="#FFFFFF" />
                        <path d="M46 70 L43 78 M54 70 L57 78" stroke="#FFFFFF" stroke-width="3.2" stroke-linecap="round" />
                    </svg>
                    <div class="spider-code">{{ $code }}</div>
                </div>
            </div>
        </div>

        <section class="error-content">
            <div class="error-hero" aria-label="Kode status {{ $code }}">
                @if ($hasZeroCenter)
                    <span class="error-digit">{{ $code[0] }}</span>
                    <svg class="error-gear" viewBox="0 0 100 100" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                        <path fill="#FFFFFF" fill-rule="evenodd" clip-rule="evenodd" d="M43 6 L57 6 L59.4 17.6 C62.7 18.5 65.8 19.8 68.7 21.5 L78.6 14.9 L88.5 24.8 L81.9 34.7 C83.6 37.6 84.9 40.7 85.8 44 L97.4 46.4 L97.4 60.4 L85.8 62.8 C84.9 66.1 83.6 69.2 81.9 72.1 L88.5 82 L78.6 91.9 L68.7 85.3 C65.8 87 62.7 88.3 59.4 89.2 L57 100 L43 100 L40.6 89.2 C37.3 88.3 34.2 87 31.3 85.3 L21.4 91.9 L11.5 82 L18.1 72.1 C16.4 69.2 15.1 66.1 14.2 62.8 L2.6 60.4 L2.6 46.4 L14.2 44 C15.1 40.7 16.4 37.6 18.1 34.7 L11.5 24.8 L21.4 14.9 L31.3 21.5 C34.2 19.8 37.3 18.5 40.6 17.6 L43 6 Z M50 38 A15 15 0 1 0 50 68 A15 15 0 1 0 50 38 Z" transform="translate(0 -3)" />
                    </svg>
                    <span class="error-digit">{{ $code[2] }}</span>
                @else
                    <span class="error-digit">{{ $code }}</span>
                    <svg class="error-gear error-gear-small" viewBox="0 0 100 100" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                        <path fill="#FFFFFF" fill-rule="evenodd" clip-rule="evenodd" d="M43 6 L57 6 L59.4 17.6 C62.7 18.5 65.8 19.8 68.7 21.5 L78.6 14.9 L88.5 24.8 L81.9 34.7 C83.6 37.6 84.9 40.7 85.8 44 L97.4 46.4 L97.4 60.4 L85.8 62.8 C84.9 66.1 83.6 69.2 81.9 72.1 L88.5 82 L78.6 91.9 L68.7 85.3 C65.8 87 62.7 88.3 59.4 89.2 L57 100 L43 100 L40.6 89.2 C37.3 88.3 34.2 87 31.3 85.3 L21.4 91.9 L11.5 82 L18.1 72.1 C16.4 69.2 15.1 66.1 14.2 62.8 L2.6 60.4 L2.6 46.4 L14.2 44 C15.1 40.7 16.4 37.6 18.1 34.7 L11.5 24.8 L21.4 14.9 L31.3 21.5 C34.2 19.8 37.3 18.5 40.6 17.6 L43 6 Z M50 38 A15 15 0 1 0 50 68 A15 15 0 1 0 50 38 Z" transform="translate(0 -3)" />
                    </svg>
                @endif
            </div>

            <h1 class="error-headline">@yield('headline', 'TERJADI KESALAHAN')</h1>
            <p class="error-description">@yield('description', 'Permintaan tidak dapat diproses saat ini.')</p>

            <div class="error-actions">
                <a href="{{ $homeUrl }}" class="error-btn error-btn-primary">Ke Beranda</a>
                <button type="button" class="error-btn" onclick="if (window.history.length > 1) { window.history.back(); } else { window.location.href = '{{ $homeUrl }}'; }">Halaman Sebelumnya</button>
                @if (!empty($showReload))
                    <button type="button" class="error-btn" onclick="window.location.reload()">Muat Ulang</button>
                @endif
            </div>
        </section>
    </main>
</body>
</html>
