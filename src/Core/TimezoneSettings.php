<?php
declare(strict_types=1);

namespace ZkTimeNet\Core;

use DateTimeZone;

/** Resuelve y valida la zona horaria global usando la base de zonas disponible en PHP. */
final class TimezoneSettings
{
    public const PHP_DEFAULT = 'php';

    /** @var list<string>|null */
    private static ?array $cachedIdentifiers = null;

    /** @return list<string> Identificadores reconocidos por la base de zonas horarias de PHP. */
    public static function identifiers(): array
    {
        if (self::$cachedIdentifiers === null) {
            $identifiers = DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC);
            sort($identifiers, SORT_STRING);
            self::$cachedIdentifiers = array_values(array_unique($identifiers));
        }
        return self::$cachedIdentifiers;
    }

    public static function isValidSelection(string $selection): bool
    {
        return $selection === self::PHP_DEFAULT || in_array($selection, self::identifiers(), true);
    }

    /** Los valores ausentes o inválidos vuelven al comportamiento de php.ini. */
    public static function normalize(mixed $selection): string
    {
        if (!is_string($selection)) {
            return self::PHP_DEFAULT;
        }

        $selection = trim($selection);
        return self::isValidSelection($selection) ? $selection : self::PHP_DEFAULT;
    }

    /** Aplica únicamente una zona IANA seleccionada; "php" deja intacto el default de PHP. */
    public static function apply(string $selection): void
    {
        if ($selection === self::PHP_DEFAULT) {
            return;
        }

        if (in_array($selection, self::identifiers(), true)) {
            date_default_timezone_set($selection);
        }
    }
}
