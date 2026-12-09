<?php

function luxThemeColorTokens(?string $color): string
{
    $hex = is_string($color) && preg_match('/^#[0-9a-fA-F]{6}$/', $color)
        ? strtolower($color)
        : '#4f46e5';
    $rgb = [
        hexdec(substr($hex, 1, 2)),
        hexdec(substr($hex, 3, 2)),
        hexdec(substr($hex, 5, 2)),
    ];

    $toHex = static function (array $channels): string {
        return '#' . implode('', array_map(
            static fn (int $channel): string => str_pad(dechex(max(0, min(255, $channel))), 2, '0', STR_PAD_LEFT),
            $channels
        ));
    };
    $luminance = static function (array $channels): float {
        $linear = array_map(static function (int $channel): float {
            $value = $channel / 255;
            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, $channels);
        return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
    };

    $darkInk = [32, 40, 58];
    $colorLuminance = $luminance($rgb);
    $darkInkLuminance = $luminance($darkInk);
    $contrastWithWhite = 1.05 / ($colorLuminance + 0.05);
    $contrastWithDark = ($colorLuminance + 0.05) / ($darkInkLuminance + 0.05);
    $buttonInk = $contrastWithWhite >= $contrastWithDark ? '#ffffff' : $toHex($darkInk);

    $textRgb = $rgb;
    for ($iteration = 0; $iteration < 24; $iteration++) {
        $textLuminance = $luminance($textRgb);
        if (1.05 / ($textLuminance + 0.05) >= 4.5) {
            break;
        }
        $textRgb = array_map(static fn (int $channel): int => (int) round($channel * 0.9), $textRgb);
    }

    $hoverRgb = array_map(static fn (int $channel): int => (int) round($channel * 0.82), $rgb);
    $softRgb = array_map(static fn (int $channel): int => (int) round($channel + (255 - $channel) * 0.92), $rgb);

    return '--lux-primary:' . $hex
        . ';--lux-primary-rgb:' . implode(', ', $rgb)
        . ';--lux-primary-hover:' . $toHex($hoverRgb)
        . ';--lux-primary-soft:' . $toHex($softRgb)
        . ';--lux-primary-ink:' . $toHex($textRgb)
        . ';--lux-primary-contrast:' . $buttonInk;
}

function luxThemeVariablesForCompany(int $companyId): string
{
    static $cache = [];

    if (array_key_exists($companyId, $cache)) {
        return $cache[$companyId];
    }
    if ($companyId < 1) {
        return $cache[$companyId] = luxThemeColorTokens(null);
    }

    $pdo = getDB();
    $column = $pdo->prepare('
        SELECT COUNT(*)
        FROM information_schema.columns
        WHERE table_schema = DATABASE()
          AND table_name = ?
          AND column_name = ?
    ');
    $column->execute(['company_settings', 'cor_primaria']);
    if ((int) $column->fetchColumn() === 0) {
        return $cache[$companyId] = luxThemeColorTokens(null);
    }

    $stmt = $pdo->prepare('SELECT cor_primaria FROM company_settings WHERE company_id = ?');
    $stmt->execute([$companyId]);
    $color = $stmt->fetchColumn();

    return $cache[$companyId] = luxThemeColorTokens(is_string($color) ? $color : null);
}
