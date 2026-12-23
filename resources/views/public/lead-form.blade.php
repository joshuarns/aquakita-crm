<!DOCTYPE html>
<html lang="{{ $form->locale ?: 'es' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $form->name }}</title>
    @if ($form->analytics_id)
        @if (Str::startsWith($form->analytics_id, 'GTM-'))
            {{-- Google Tag Manager --}}
            <script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer','{{ $form->analytics_id }}');</script>
        @else
            {{-- Google Analytics 4 (gtag.js) --}}
            <script async src="https://www.googletagmanager.com/gtag/js?id={{ $form->analytics_id }}"></script>
            <script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config','{{ $form->analytics_id }}');</script>
        @endif
    @endif
    @php($accent = $form->accent_color ?: '#0e7490')
    @php($s = $form->style())
    <style>
        :root {
            --accent: {{ $accent }};
            --aq-bg: {{ $s['bg'] }};
            --aq-text: {{ $s['text'] }};
            --aq-border: {{ $s['border'] }};
            --aq-radius: {{ $s['radius'] }}px;
            --aq-padding: {{ $s['padding'] }}px;
            --aq-field-radius: {{ $s['field_radius'] }}px;
        }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body {
            font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            color: var(--aq-text); background: transparent; line-height: 1.5;
        }
        .aq-card {
            max-width: 520px; margin: 0 auto; padding: var(--aq-padding);
            background: var(--aq-bg); border: 1px solid var(--aq-border); border-radius: var(--aq-radius);
        }
        .aq-field { margin-bottom: 16px; }
        .aq-label { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; border: 0; }
        .aq-req { color: #dc2626; }
        .aq-input, .aq-select, .aq-textarea {
            width: 100%; padding: 10px 12px; font-size: 14px; color: #111827;
            border: 1px solid #d1d5db; border-radius: var(--aq-field-radius); background: #fff; transition: border-color .15s, box-shadow .15s;
        }
        .aq-input:focus, .aq-select:focus, .aq-textarea:focus {
            outline: none; border-color: var(--accent); box-shadow: 0 0 0 3px color-mix(in srgb, var(--accent) 25%, transparent);
        }
        .aq-textarea { min-height: 96px; resize: vertical; }
        .aq-error { color: #dc2626; font-size: 12px; margin-top: 5px; }
        .cf-turnstile { margin: 2px 0 4px; }
        .aq-btn {
            width: 100%; padding: 12px 16px; font-size: 14px; font-weight: 600; color: #fff;
            background: var(--accent); border: 0; border-radius: var(--aq-field-radius); cursor: pointer; transition: filter .15s;
        }
        .aq-btn:hover { filter: brightness(0.93); }
        .aq-alert { padding: 12px 14px; border-radius: 9px; font-size: 14px; margin-bottom: 16px; }
        .aq-alert-error { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
        .aq-success { text-align: center; padding: 24px 8px; }
        .aq-success svg { width: 48px; height: 48px; color: var(--accent); }
        .aq-success h2 { margin: 12px 0 4px; font-size: 18px; color: #111827; }
        .aq-success p { margin: 0; color: #6b7280; font-size: 14px; }
        .aq-wa-btn {
            display: inline-flex; align-items: center; gap: 8px; margin-top: 18px;
            padding: 11px 18px; border-radius: 9px; background: #25D366; color: #fff;
            font-size: 14px; font-weight: 600; text-decoration: none; transition: filter .15s;
        }
        .aq-wa-btn:hover { filter: brightness(0.95); }
        .aq-hp { position: absolute; left: -9999px; width: 1px; height: 1px; overflow: hidden; }
    </style>
    @if (config('services.turnstile.site_key'))
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    @endif
</head>
<body>
    @if ($form->analytics_id && Str::startsWith($form->analytics_id, 'GTM-'))
        <noscript><iframe src="https://www.googletagmanager.com/ns.html?id={{ $form->analytics_id }}" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
    @endif
    <div class="aq-card">
        @if ($success)
            <div class="aq-success">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline>
                </svg>
                <h2>{{ $t['thanks'] }}</h2>
                <p>{{ $form->success_message ?: $t['success_default'] }}</p>
                @if (! empty($whatsapp))
                    <a class="aq-wa-btn" href="{{ $whatsapp }}" target="_blank" rel="noopener">
                        <svg viewBox="0 0 24 24" fill="currentColor" width="18" height="18"><path d="M12.04 2c-5.46 0-9.9 4.44-9.9 9.9 0 1.75.46 3.45 1.32 4.95L2 22l5.3-1.38a9.87 9.87 0 0 0 4.73 1.2h.01c5.46 0 9.9-4.44 9.9-9.9 0-2.64-1.03-5.13-2.9-7A9.82 9.82 0 0 0 12.04 2Zm5.8 14.17c-.25.69-1.44 1.32-1.98 1.37-.53.05-1.02.24-3.45-.72-2.9-1.15-4.76-4.12-4.9-4.31-.14-.19-1.18-1.57-1.18-3s.75-2.13 1.02-2.42c.27-.29.58-.36.78-.36l.56.01c.18.01.42-.07.66.5.25.6.84 2.06.91 2.2.07.14.12.31.02.5-.1.19-.15.31-.29.48-.14.17-.3.38-.43.5-.14.14-.29.29-.12.57.17.29.74 1.22 1.59 1.98 1.09.97 2.01 1.27 2.3 1.42.29.14.46.12.63-.07.17-.19.72-.84.91-1.13.19-.29.39-.24.66-.14.27.1 1.7.8 1.99.95.29.14.48.21.55.33.07.12.07.69-.18 1.37Z"/></svg>
                        {{ $form->whatsapp_label ?: $t['whatsapp'] }}
                    </a>
                @endif
            </div>
            <script>
                try { window.parent.postMessage({ aquakitaForm: '{{ $form->token }}', submitted: true }, '*'); } catch (e) {}
                @if ($form->analytics_id)
                try {
                    window.dataLayer = window.dataLayer || [];
                    window.dataLayer.push({ event: 'aquakita_form_submit', form_id: '{{ $form->token }}', form_name: @json($form->name) });
                    if (typeof window.gtag === 'function') { gtag('event', 'generate_lead', { form_id: '{{ $form->token }}', form_name: @json($form->name) }); }
                } catch (e) {}
                @endif
            </script>
            @if ($redirect)
                <script>
                    (function () {
                        try {
                            window.parent.postMessage({ aquakitaForm: '{{ $form->token }}', redirect: '{{ $redirect }}' }, '*');
                        } catch (e) {}
                        setTimeout(function () { window.top.location.href = @json($redirect); }, 1200);
                    })();
                </script>
            @endif
        @else
            @if ($error)
                <div class="aq-alert aq-alert-error">{{ $error }}</div>
            @endif

            <form method="POST" action="{{ route('public.forms.submit', $form->token) }}" novalidate>
                <input type="hidden" name="_nonce" value="{{ $nonce }}">

                {{-- Página desde la que se envió (la del sitio del cliente, no la del iframe).
                     La rellena JS con la URL del padre; se conserva en reintentos vía $old. --}}
                <input type="hidden" name="page_url" id="aq-page-url" value="{{ $old['page_url'] ?? '' }}">

                {{-- Honeypot: invisible para humanos, tentador para bots. --}}
                <div class="aq-hp" aria-hidden="true">
                    <label>{{ $t['honeypot'] }}
                        <input type="text" name="website" tabindex="-1" autocomplete="off">
                    </label>
                </div>

                @foreach ($fields as $field)
                    @php($key = $field['key'])
                    @php($value = $old[$key] ?? '')
                    @php($placeholder = $field['label'].($field['required'] ? ' *' : ''))
                    <div class="aq-field">
                        <label class="aq-label" for="aq-{{ $key }}">
                            {{ $field['label'] }}@if ($field['required'])<span class="aq-req"> *</span>@endif
                        </label>

                        @if ($field['type'] === 'textarea')
                            <textarea id="aq-{{ $key }}" name="{{ $key }}" class="aq-textarea" placeholder="{{ $placeholder }}" @if ($field['required']) required @endif>{{ $value }}</textarea>
                        @elseif ($field['type'] === 'select')
                            <select id="aq-{{ $key }}" name="{{ $key }}" class="aq-select" @if ($field['required']) required @endif>
                                <option value="">{{ $placeholder }}</option>
                                @foreach (($options[$key] ?? []) as $option)
                                    <option value="{{ $option->id }}" @selected((string) $value === (string) $option->id)>{{ $option->name }}</option>
                                @endforeach
                            </select>
                        @else
                            <input id="aq-{{ $key }}" name="{{ $key }}" type="{{ $field['type'] }}" class="aq-input"
                                   value="{{ $value }}" placeholder="{{ $placeholder }}" @if ($field['required']) required @endif>
                        @endif

                        @if (! empty($fieldErrors[$key]))
                            <div class="aq-error">{{ $fieldErrors[$key][0] }}</div>
                        @endif
                    </div>
                @endforeach

                @if ($siteKey = config('services.turnstile.site_key'))
                    <div class="cf-turnstile" data-sitekey="{{ $siteKey }}" data-size="flexible"></div>
                @endif

                <button type="submit" class="aq-btn">{{ $form->submit_label ?: $t['submit'] }}</button>
            </form>
        @endif
    </div>

    <script>
        (function () {
            // Página de origen: la URL del sitio del cliente donde está incrustado el
            // formulario. Dentro de un iframe, el script de incrustación la pasa en el
            // hash (#aqref=...); si no, usamos document.referrer (la página padre).
            try {
                var pageField = document.getElementById('aq-page-url');
                if (pageField && !pageField.value) {
                    var ref = '';
                    var m = (window.location.hash || '').match(/aqref=([^&]+)/);
                    if (m) {
                        try { ref = decodeURIComponent(m[1]); } catch (e) { ref = ''; }
                    }
                    if (!ref) { ref = document.referrer || ''; }
                    if (/^https?:\/\//i.test(ref)) { pageField.value = ref; }
                }
            } catch (e) {}

            // Registrar la vista (impresión) del formulario una sola vez por
            // sesión, para calcular la tasa de conversión/rebote. Omitimos la
            // previsualización interna del CRM: un iframe cuyo origen es el propio
            // dominio del CRM (o sin URL de origen) no cuenta como visita real.
            try {
                var token = '{{ $form->token }}';
                var vkey = 'aqv-' + token;
                var seen = false;
                try { seen = sessionStorage.getItem(vkey) === '1'; } catch (e) {}
                if (!seen) {
                    var pageUrl = (pageField && pageField.value) || '';
                    var originHost = '';
                    try { originHost = pageUrl ? new URL(pageUrl).host : ''; } catch (e) {}
                    var inIframe = window.self !== window.top;
                    var isPreview = inIframe && (originHost === '' || originHost === window.location.host);
                    if (!isPreview) {
                        var url = '{{ route('public.forms.view', $form->token) }}';
                        var body = new FormData();
                        body.append('page_url', pageUrl);
                        if (navigator.sendBeacon) {
                            navigator.sendBeacon(url, body);
                        } else {
                            fetch(url, { method: 'POST', body: body, keepalive: true });
                        }
                        try { sessionStorage.setItem(vkey, '1'); } catch (e) {}
                    }
                }
            } catch (e) {}
        })();

        (function () {
            var token = '{{ $form->token }}';
            function reportHeight() {
                try {
                    var doc = document.documentElement;
                    var h = Math.max(document.body.scrollHeight, document.body.offsetHeight, doc.scrollHeight, doc.offsetHeight);
                    window.parent.postMessage({ aquakitaForm: token, height: h }, '*');
                } catch (e) {}
            }
            window.addEventListener('load', reportHeight);
            window.addEventListener('resize', reportHeight);
            if (window.ResizeObserver) {
                new ResizeObserver(reportHeight).observe(document.body);
            }
            // Widgets que cargan tarde (Turnstile, fuentes) crecen la página después
            // del primer reporte: reenviamos la altura varias veces para no cortar el botón.
            [100, 400, 900, 1800, 3000].forEach(function (ms) { setTimeout(reportHeight, ms); });
            reportHeight();
        })();
    </script>
</body>
</html>
