<form class="ui large grey segment form" id="module-telfin-pbx-form">
    {{ form.render('id') }}

    <h4 class="ui dividing header">{{ t._('module_telfin_pbx_headerConnection') }}</h4>

    <div class="ten wide field disability">
        <label>{{ t._('module_telfin_pbx_apiHost') }}</label>
        {{ form.render('apiHost') }}
    </div>

    <div class="ten wide field disability">
        <label>{{ t._('module_telfin_pbx_appId') }}</label>
        {{ form.render('appId') }}
    </div>

    <div class="ten wide field disability">
        <label>{{ t._('module_telfin_pbx_appSecret') }}</label>
        {{ form.render('appSecret') }}
        <div class="ui small message">{{ t._('module_telfin_pbx_appHint') }}</div>
    </div>

    <div class="field">
        {% if lastError is not empty %}
            <div class="ui small red label">{{ t._('module_telfin_pbx_lastError') }}: {{ lastError|e }}</div>
        {% elseif lastSyncAt is not empty %}
            <div class="ui small green label">{{ t._('module_telfin_pbx_lastSyncAt') }}: {{ lastSyncAt }}</div>
        {% else %}
            <div class="ui small grey label">{{ t._('module_telfin_pbx_notSyncedYet') }}</div>
        {% endif %}
        {% if offset is not empty %}
            <div class="ui small basic label">{{ t._('module_telfin_pbx_offset') }}: {{ offset }}</div>
        {% endif %}
    </div>

    <h4 class="ui dividing header">{{ t._('module_telfin_pbx_headerImport') }}</h4>

    <div class="field disability">
        <div class="ui toggle checkbox">
            <input type="checkbox" name="downloadRecordings" value="1"{% if downloadRecordings %} checked{% endif %}>
            <label>{{ t._('module_telfin_pbx_downloadRecordings') }}</label>
        </div>
    </div>

    <div class="ten wide field disability">
        <label>{{ t._('module_telfin_pbx_excludedNumbers') }}</label>
        {{ form.render('excludedNumbers') }}
        <div class="ui small message">{{ t._('module_telfin_pbx_excludedNumbersHint') }}</div>
    </div>

    <div class="fields">
        <div class="four wide field disability">
            <label>{{ t._('module_telfin_pbx_initialDays') }}</label>
            {{ form.render('initialDays') }}
        </div>
        <div class="four wide field disability">
            <label>{{ t._('module_telfin_pbx_gap') }}</label>
            {{ form.render('gap') }}
        </div>
    </div>
    <div class="ui small message">{{ t._('module_telfin_pbx_initialDaysHint') }}</div>
    <div class="ui small message">{{ t._('module_telfin_pbx_timeHint') }}</div>

    <h4 class="ui dividing header">{{ t._('module_telfin_pbx_headerExport') }}</h4>
    <div class="ui small message">
        {{ t._('module_telfin_pbx_restHint') }}<br>
        <code>GET /pbxcore/telfin-pbx/cdr?offset=0&amp;limit=450</code>
    </div>

    {{ partial("partials/submitbutton",['indexurl':'pbx-extension-modules/index/']) }}
</form>
