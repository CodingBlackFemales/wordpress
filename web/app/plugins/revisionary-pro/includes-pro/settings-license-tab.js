jQuery(function ($) {
    var $tabs = $('#publishpress-revisions-settings-tabs');
    if (!$tabs.length) {
        return;
    }

    function syncLicenseTabSubmit() {
        var licenseActive = $tabs.children('.nav-tab-license').hasClass('nav-tab-active');
        $('body').toggleClass('rvy-settings-license-tab', licenseActive);
    }

    $tabs.on('click', 'li', function () {
        window.setTimeout(syncLicenseTabSubmit, 0);
    });

    syncLicenseTabSubmit();
});