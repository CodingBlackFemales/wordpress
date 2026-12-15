jQuery(function ($) {
    var $form = $('#pp_settings_form');
    if (!$form.length) {
        return;
    }

    function syncLicenseTabSubmit() {
        var licenseActive = $('#pp-settings-tab-install').attr('aria-selected') === 'true';
        $form.find('input[name="presspermit_submit"]').toggle(!licenseActive);
    }

    $form.on('click', 'a[role="tab"]', function () {
        window.setTimeout(syncLicenseTabSubmit, 0);
    });

    syncLicenseTabSubmit();
});