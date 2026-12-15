<?php

namespace PublishPress\WordPressLicenseScreen;

/**
 * Decides what the license screen shows.
 *
 * A stored key stays in the plugin so current users can keep it.
 * An empty key means a new user. New users install the Hub.
 */
class LicenseBoxPolicy
{
    /**
     * The key field is for a site that still keeps its own key.
     * An active Hub hides the field.
     *
     * @param string $storedKey Raw stored license key. Empty when the site has no key.
     * @param bool   $hubActive True when PublishPress Hub is active.
     */
    public function showsKeyField(string $storedKey, bool $hubActive = false): bool
    {
        if ($hubActive) {
            return false;
        }

        return trim($storedKey) !== '';
    }

    /**
     * A posted key is stored only when the site already has one.
     *
     * @param string $storedKey Raw stored license key.
     */
    public function acceptsSubmittedKey(string $storedKey): bool
    {
        return trim($storedKey) !== '';
    }

    public function showsHubInstallMessage(bool $hubActive): bool
    {
        return ! $hubActive;
    }
}
