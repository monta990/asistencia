<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use ZkTimeNet\Core\TimezoneSettings;

$originalTimezone = date_default_timezone_get();
try {
    $identifiers = TimezoneSettings::identifiers();
    if (!in_array('America/Hermosillo', $identifiers, true) || !in_array('UTC', $identifiers, true)) {
        throw new RuntimeException('PHP timezone identifiers must include common IANA zones.');
    }
    if (TimezoneSettings::normalize(null) !== TimezoneSettings::PHP_DEFAULT
        || TimezoneSettings::normalize('invalid/timezone') !== TimezoneSettings::PHP_DEFAULT
        || TimezoneSettings::normalize('php') !== TimezoneSettings::PHP_DEFAULT) {
        throw new RuntimeException('Missing or invalid timezone preferences must fall back to PHP.');
    }
    if (TimezoneSettings::normalize('America/Hermosillo') !== 'America/Hermosillo'
        || !TimezoneSettings::isValidSelection('America/Hermosillo')
        || !TimezoneSettings::isValidSelection(TimezoneSettings::PHP_DEFAULT)
        || TimezoneSettings::isValidSelection('CST')) {
        throw new RuntimeException('Timezone selection validation failed.');
    }
    TimezoneSettings::apply('America/Hermosillo');
    if (date_default_timezone_get() !== 'America/Hermosillo') {
        throw new RuntimeException('Application timezone override was not applied.');
    }
    echo "timezone-settings-smoke: OK (" . count($identifiers) . " PHP zones)\n";
} finally {
    date_default_timezone_set($originalTimezone);
}
