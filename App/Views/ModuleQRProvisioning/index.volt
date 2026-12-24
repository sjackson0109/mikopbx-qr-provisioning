<?php
// Same-version installs can serve this view with an already loaded controller.
$qrLabels ??= new \Modules\ModuleQRProvisioning\App\Labels($WebAdminLanguage ?? 'en');
$qrEmployee ??= '';
?>
{% if qrEmployee %}
<!doctype html>
<html class="qrp-embedded">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ qrLabels.text('qr_open') }}</title>
    <link rel="stylesheet" href="/admin-cabinet/assets/css/vendor/semantic/reset.min.css">
    <link rel="stylesheet" href="/admin-cabinet/assets/css/vendor/semantic/site.min.css">
    <link rel="stylesheet" href="/admin-cabinet/assets/css/vendor/semantic/button.min.css">
    <link rel="stylesheet" href="/admin-cabinet/assets/css/custom.css">
</head>
<body>
{% endif %}
<link rel="stylesheet" href="/admin-cabinet/assets/css/cache/ModuleQRProvisioning/provisioning.css">
<script id="qrp-labels" type="application/json">{{ qrLabels.json() }}</script>
<section id="qr-provisioning-ui" class="qrp-shell" aria-label="{{ qrLabels.text('qr_open') }}" data-employee="{{ qrEmployee }}">
    <p id="qrp-http-note" class="qrp-notice" hidden>{{ qrLabels.text('qr_http_note') }}</p>
    <div id="qrp-notice" class="qrp-notice" role="status" aria-live="polite" hidden></div>
    <div id="qrp-body" hidden>
        {% if not qrEmployee %}
        <form id="qrp-defaults" class="qrp-panel">
            <h3>{{ qrLabels.text('qr_server_defaults') }}</h3>
            <p class="qrp-note">{{ qrLabels.text('qr_server_defaults_note') }}</p>
            <div class="qrp-grid">
                <label class="qrp-field"><span>{{ qrLabels.text('qr_server') }}</span><input name="default_server" type="text" maxlength="253" autocomplete="off"></label>
                <label class="qrp-field"><span>{{ qrLabels.text('qr_port') }}</span><input name="default_port" type="number" min="1" max="65535"></label>
                <label class="qrp-field"><span>{{ qrLabels.text('qr_transport') }}</span><span class="qrp-select"><select name="default_transport"><option value="">{{ qrLabels.text('qr_automatic') }}</option><option value="udp">UDP</option><option value="tcp">TCP</option><option value="tls">TLS</option></select></span></label>
                <label class="qrp-field"><span>{{ qrLabels.text('qr_voicemail') }}</span><input name="default_voicemail_number" type="text" maxlength="32" autocomplete="off"></label>
                <label class="qrp-field"><span>{{ qrLabels.text('qr_expiration') }}</span><input name="default_expires_in" type="number" min="1" max="{{ qrTokenMaxMinutes }}" value="{{ qrTokenDefaultMinutes }}" required></label>
            </div>
            <button class="ui primary button qrp-button qrp-spaced-button" type="submit">{{ qrLabels.text('qr_save_defaults') }}</button>
        </form>
        {% endif %}
        <section class="qrp-panel" aria-labelledby="qrp-accounts-title"{% if qrEmployee %} hidden{% endif %}>
            <div class="qrp-header">
                <h3 id="qrp-accounts-title">{{ qrLabels.text('qr_accounts') }}</h3>
                <label class="qrp-field" data-field="search"><span>{{ qrLabels.text('qr_search') }}</span><input name="search" type="search" autocomplete="off"></label>
            </div>
            <div class="qrp-table-scroll">
                <table class="qrp-table">
                    <thead><tr><th scope="col">{{ qrLabels.text('qr_extension') }}</th><th scope="col">{{ qrLabels.text('qr_employee') }}</th><th scope="col">{{ qrLabels.text('qr_auth_username') }}</th><th scope="col">{{ qrLabels.text('qr_server') }}</th><th scope="col">{{ qrLabels.text('qr_transport') }}</th><th scope="col">{{ qrLabels.text('qr_status') }}</th><th scope="col">{{ qrLabels.text('qr_action') }}</th></tr></thead>
                    <tbody id="qrp-accounts"></tbody>
                </table>
            </div>
        </section>

        <div class="qrp-workspace">
            <form id="qrp-form" class="qrp-panel">
                <h3>{{ qrLabels.text('qr_settings') }}</h3>
                <p id="qrp-selected" class="qrp-selected"{% if qrEmployee %} hidden{% endif %}></p>
                <fieldset id="qrp-fields" disabled>
                    <div class="qrp-grid">
                        <label class="qrp-field"><span>{{ qrLabels.text('qr_profile') }}</span><span class="qrp-select"><select name="profile"></select></span></label>
                        <label class="qrp-field"{% if qrEmployee %} hidden{% endif %}><span>{{ qrLabels.text('qr_mode') }}</span><span class="qrp-select"><select name="mode"></select></span></label>
                        <label class="qrp-field" data-field="caller_id_method" hidden><span>{{ qrLabels.text('qr_caller_id') }}</span><span class="qrp-select"><select name="caller_id_method"><option value="from_username">From Username</option><option value="p_preferred_identity">P-Preferred-Identity</option><option value="p_asserted_identity">P-Asserted-Identity</option><option value="remote_party_id">Remote-Party-ID</option></select></span></label>
                    </div>
                    {% if not qrEmployee %}
                    <p id="qrp-profile-note" class="qrp-note"></p>
                    <div class="qrp-permissions">
                        <button class="qrp-switch" type="button" name="copy" role="switch" aria-checked="false">
                            <span aria-hidden="true"></span>{{ qrLabels.text('qr_copy_option') }}
                        </button>
                        <button class="qrp-switch" type="button" name="allow_sensitive" role="switch" aria-checked="false" hidden>
                            <span aria-hidden="true"></span>{{ qrLabels.text('qr_consent_label') }}
                        </button>
                    </div>
                    {% endif %}
                    <button class="ui primary button qrp-button qrp-spaced-button" type="submit" id="qrp-generate">{{ qrLabels.text('qr_generate') }}</button>
                </fieldset>
            </form>

            <section class="qrp-panel qrp-preview" aria-labelledby="qrp-preview-title">
                <h3 id="qrp-preview-title">{{ qrLabels.text('qr_preview') }}</h3>
                <p id="qrp-preview-empty" class="qrp-note">{{ qrLabels.text('qr_preview_empty') }}</p>
                <img id="qrp-image" alt="{{ qrLabels.text('qr_preview') }}" hidden>
                <p id="qrp-expiry" class="qrp-note" hidden></p>
                <dl id="qrp-manual" hidden></dl>
                <div class="qrp-actions">
                    <a class="ui basic button qrp-button" id="qrp-download" download="provisioning.png" hidden>{{ qrLabels.text('qr_download') }}</a>
                    {% if qrEmployee %}
                    <button class="ui basic button qrp-button" id="qrp-email" type="button" hidden>{{ qrLabels.text('qr_email_send') }}</button>
                    {% endif %}
                    <button class="ui basic button qrp-button" id="qrp-copy" type="button" hidden>{{ qrLabels.text('qr_copy') }}</button>
                    <button class="ui basic button qrp-button" id="qrp-clear" type="button" hidden>{{ qrLabels.text('qr_clear') }}</button>
                </div>
                {% if qrEmployee %}
                <p id="qrp-email-status" class="qrp-note qrp-email-status" role="status" hidden></p>
                {% endif %}
                <label class="qrp-field qrp-copy-field" id="qrp-copy-field" hidden>
                    <span>{{ qrLabels.text('qr_copy_manually') }}</span>
                    <textarea id="qrp-copy-text" rows="3" readonly></textarea>
                </label>
            </section>
        </div>
        {% if not qrEmployee %}
        <section class="qrp-panel" aria-labelledby="qrp-active-title">
            <div class="qrp-header">
                <h3 id="qrp-active-title">{{ qrLabels.text('qr_active') }}</h3>
                <button class="ui basic button qrp-button" id="qrp-refresh" type="button" disabled>{{ qrLabels.text('qr_refresh') }}</button>
            </div>
            <div id="qrp-tickets" class="qrp-tickets"></div>
        </section>
        {% endif %}
    </div>
</section>
<script defer src="/admin-cabinet/assets/js/cache/ModuleQRProvisioning/provisioning.js"></script>
{% if qrEmployee %}
</body>
</html>
{% endif %}
