(function () {
    var FIELDS = ['name', 'module_name', 'events', 'address', 'key_value', 'signing_secret'];

    function valueOf(id) {
        return document.getElementById(id).value.trim();
    }

    function problems() {
        var messages = window.konnekFormMessages;
        var found = {};
        // A saved subscription keeps its key and signing secret when these are left empty.
        var saved = document.getElementsByName('record')[0].value !== '';
        (saved ? ['name', 'module_name'] : ['name', 'module_name', 'key_value', 'signing_secret']).forEach(function (id) {
            if (valueOf(id) === '') {
                found[id] = messages.required;
            }
        });
        if (document.getElementById('events').selectedOptions.length === 0) {
            found.events = messages.noEvent;
        }
        var address = valueOf('address');
        if (address === '') {
            found.address = messages.required;
        } else if (!/^https?:\/\//i.test(address)) {
            found.address = messages.badAddress;
        }
        return found;
    }

    function show(found) {
        FIELDS.forEach(function (id) {
            var shown = document.getElementById(id + '_error');
            if (shown) {
                shown.parentNode.removeChild(shown);
            }
            if (found[id]) {
                var message = document.createElement('div');
                message.id = id + '_error';
                message.className = 'required validation-message';
                message.textContent = found[id];
                document.getElementById(id).parentNode.appendChild(message);
            }
        });
    }

    function install() {
        var suiteCrmCheck = window.check_form;
        window.check_form = function (formName) {
            if (formName !== 'EditView') {
                return suiteCrmCheck(formName);
            }
            var found = problems();
            show(found);
            var valid = Object.keys(found).length === 0;
            if (valid) {
                // SuiteCRM's own check does this on a valid form; without it the browser asks "leave this page?".
                window.disableOnUnloadEditView(document.forms.EditView);
            }
            return valid;
        };
        show(window.konnekFormErrors || {});
    }

    if (document.readyState === 'complete') {
        install();
    } else {
        window.addEventListener('load', install);
    }
})();
