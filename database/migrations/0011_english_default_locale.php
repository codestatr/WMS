<?php

declare(strict_types=1);

return new class {
    public function up(PDO $pdo): void
    {
        // The former Kenya default was Swahili. Preserve users' saved language
        // preferences while making English the tenant and country default.
        $pdo->exec("UPDATE tenants SET default_locale = 'en' WHERE default_locale = 'sw'");
        $pdo->exec("UPDATE country_settings SET default_locale = 'en' WHERE iso2 = 'KE' AND default_locale = 'sw'");
    }

    public function down(PDO $pdo): void
    {
        // Keep English as the default; saved user language preferences are untouched.
    }
};
