<?php

namespace PublishPress\WordPressLicenseScreen;

/**
 * Download location for the current Hub build.
 *
 * The path ends in /latest, so the installer does not look up a version.
 */
class HubRelease
{
    public const DOWNLOAD_URL = 'https://pkg.publishpress.com/v1/packages/download/publishpress-hub/latest';
}
