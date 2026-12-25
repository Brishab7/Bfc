<?php
// Premium member card (black / orange / gold, club colours) + approval email.
// The PNG is drawn with GD when available. Email uses PHP mail() with the
// card attached; on hosting without working mail, configure SMTP/host mail
// or use the dashboard download instead. Never put mail passwords in chat.

function card_font(bool $bold = false): ?string {
    $candidates = $bold ? [
        BASE_PATH . '/assets/fonts/DejaVuSans-Bold.ttf',
        '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
        '/usr/share/fonts/TTF/DejaVuSans-Bold.ttf',
        'C:/Windows/Fonts/arialbd.ttf',
        '/System/Library/Fonts/Supplemental/Arial Bold.ttf',
    ] : [
        BASE_PATH . '/assets/fonts/DejaVuSans.ttf',
        '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
        '/usr/share/fonts/TTF/DejaVuSans.ttf',
        'C:/Windows/Fonts/arial.ttf',
        '/System/Library/Fonts/Supplemental/Arial.ttf',
    ];
    foreach ($candidates as $f) {
        if (is_file($f)) return $f;
    }
    return null;
}

function card_text($img, string $text, int $x, int $y, int $size, $color, bool $bold = false, bool $center = false): void {
    $font = card_font($bold);
    if ($font && function_exists('imagettftext')) {
        if ($center) {
            $box = imagettfbbox($size, 0, $font, $text);
            $x -= (int)(($box[2] - $box[0]) / 2);
        }
        imagettftext($img, $size, 0, $x, $y, $color, $font, $text);
    } else {
        // Built-in GD font fallback (small, but the card still generates).
        if ($center) $x -= (int)(imagefontwidth(5) * strlen($text) / 2);
        imagestring($img, 5, $x, $y - 14, $text, $color);
    }
}

/** Draw the premium card PNG. $d: name, code, type, valid, city, photo (path|null) */
function generate_member_card_png(array $d, string $dest): bool {
    if (!function_exists('imagecreatetruecolor')) return false;
    $W = 1600; $H = 1000;
    $img = imagecreatetruecolor($W, $H);
    imageantialias($img, true);
    $black  = imagecolorallocate($img, 10, 8, 6);
    $orange = imagecolorallocate($img, 255, 90, 0);
    $gold   = imagecolorallocate($img, 217, 164, 65);
    $goldL  = imagecolorallocate($img, 242, 212, 146);
    $white  = imagecolorallocate($img, 255, 255, 255);
    $cream  = imagecolorallocate($img, 255, 227, 204);
    $dark   = imagecolorallocate($img, 20, 11, 3);

    // background gradient (dark brown-black)
    for ($y = 0; $y < $H; $y++) {
        $r = (int)(36 - 26 * $y / $H); $g = (int)(20 - 12 * $y / $H); $b = (int)(7 - 1 * $y / $H);
        imageline($img, 0, $y, $W, $y, imagecolorallocate($img, max($r,0), max($g,0), max($b,0)));
    }
    // orange glow top-right (concentric translucent ellipses)
    for ($i = 18; $i > 0; $i--) {
        $c = imagecolorallocatealpha($img, 255, 90, 0, 126 - (int)($i / 2));
        imagefilledellipse($img, 1500, 180, $i * 34, $i * 22, $c);
    }
    // gold double border
    imagesetthickness($img, 5); imagerectangle($img, 16, 16, $W - 16, $H - 16, $gold);
    imagesetthickness($img, 2); imagerectangle($img, 30, 30, $W - 30, $H - 30, $gold);
    // orange diagonal stripes top-left
    imagesetthickness($img, 16);
    for ($i = 0; $i < 5; $i++) imageline($img, -40 + $i * 54, 300, 130 + $i * 54, -30, $orange);
    imagesetthickness($img, 1);

    // crest: real fan club logo (assets/logo.jpg), circular crop
    $logoPath = BASE_PATH . '/assets/logo.jpg';
    $logo = is_file($logoPath) ? @imagecreatefromjpeg($logoPath) : null;
    if ($logo) {
        $size = 262; $lx = 185 - (int)($size/2); $ly = 190 - (int)($size/2);
        $tmp = imagecreatetruecolor($size, $size);
        imagecopyresampled($tmp, $logo, 0, 0, 0, 0, $size, $size, imagesx($logo), imagesy($logo));
        for ($yy = 0; $yy < $size; $yy++) {
            for ($xx = 0; $xx < $size; $xx++) {
                $dx = $xx - $size/2; $dy = $yy - $size/2;
                if ($dx*$dx + $dy*$dy <= ($size/2)*($size/2)) {
                    imagesetpixel($img, $lx+$xx, $ly+$yy, imagecolorat($tmp, $xx, $yy));
                }
            }
        }
        imagedestroy($tmp); imagedestroy($logo);
    } else {
        imagefilledellipse($img, 185, 190, 256, 256, $orange);
        card_text($img, 'BIRGUNJ', 185, 185, 30, $white, true, true);
        card_text($img, 'ALL STARS', 185, 225, 26, $white, true, true);
    }

    // titles
    card_text($img, 'F O O T B A L L   •   P A S S I O N   •   O U R   C I T Y', 800, 92, 23, $goldL, true, true);
    card_text($img, 'BIRGUNJ', 800, 205, 92, $white, true, true);
    card_text($img, 'ALL STARS', 800, 322, 98, $gold, true, true);
    card_text($img, 'F A N   C L U B', 800, 378, 36, $white, true, true);
    card_text($img, 'Together We Support, Forever We Roar!', 800, 432, 34, $cream, false, true);

    // premium badge (orange ribbon)
    imagefilledpolygon($img, [1335,36, 1545,36, 1545,250, 1440,330, 1335,250], $orange);
    card_text($img, '★', 1440, 122, 44, $white, true, true);
    $badgeTop = strtoupper(trim(str_replace('Member', '', $d['type'] ?? 'Premium')));
    card_text($img, $badgeTop, 1440, 182, 36, $white, true, true);
    card_text($img, 'MEMBER', 1440, 228, 36, $white, true, true);
    card_text($img, '★ ★ ★', 1440, 272, 24, $white, true, true);

    // photo
    $px = 70; $py = 470; $pw = 300; $ph = 340;
    $photo = $d['photo'] ?? null;
    $src = null;
    if ($photo && is_file($photo)) {
        $mime = mime_content_type($photo);
        $src = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($photo),
            'image/png'  => @imagecreatefrompng($photo),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($photo) : null,
            default => null,
        };
    }
    if ($src) {
        $sw = imagesx($src); $sh = imagesy($src);
        $scale = max($pw / $sw, $ph / $sh);
        $cw = (int)($pw / $scale); $ch = (int)($ph / $scale);
        imagecopyresampled($img, $src, $px, $py, (int)(($sw - $cw) / 2), (int)(($sh - $ch) / 2), $pw, $ph, $cw, $ch);
        imagedestroy($src);
    } else {
        imagefilledrectangle($img, $px, $py, $px + $pw, $py + $ph, $dark);
        card_text($img, '⚽', $px + (int)($pw / 2), $py + 200, 90, $goldL, false, true);
    }
    imagesetthickness($img, 6); imagerectangle($img, $px, $py, $px + $pw, $py + $ph, $orange);
    imagesetthickness($img, 1);

    // details
    $rows = [
        ['MEMBER NAME', $d['name'] ?? ''],
        ['MEMBER ID', $d['code'] ?? ''],
        ['MEMBERSHIP TYPE', $d['type'] ?? 'Premium Member'],
        ['VALID TILL', $d['valid'] ?? ''],
    ];
    foreach ($rows as $i => [$label, $value]) {
        $y = 545 + $i * 82;
        card_text($img, $label, 430, $y, 24, $cream, true);
        card_text($img, ':', 735, $y, 26, $goldL, true);
        card_text($img, mb_substr((string)$value, 0, 30), 775, $y, 32, $i === 2 ? $orange : $white, $i === 2);
    }

    // verify QR (bottom right): scan opens member details on the website.
    // A fake card QR will not match a real member, so it shows not genuine.
    $qx = 1235; $qy = 455; $qs = 215;
    imagefilledrectangle($img, $qx-8, $qy-8, $qx+$qs+8, $qy+$qs+52, $white);
    $qrDrawn = false;
    if (!empty($d['verify_url'])) {
        $qrData = @file_get_contents(qr_image_url($d['verify_url'], 430));
        $qrImg = $qrData ? @imagecreatefromstring($qrData) : null;
        if ($qrImg) {
            imagecopyresampled($img, $qrImg, $qx, $qy, 0, 0, $qs, $qs, imagesx($qrImg), imagesy($qrImg));
            imagedestroy($qrImg); $qrDrawn = true;
        }
    }
    if (!$qrDrawn) {
        imagefilledrectangle($img, $qx, $qy, $qx+$qs, $qy+$qs, $dark);
        card_text($img, '★', $qx+(int)($qs/2), $qy+95, 40, $white, true, true);
        card_text($img, 'BIRGUNJ', $qx+(int)($qs/2), $qy+150, 28, $white, true, true);
        card_text($img, 'ALL STARS', $qx+(int)($qs/2), $qy+188, 28, $white, true, true);
    }
    card_text($img, 'SCAN TO VERIFY', $qx+(int)($qs/2), $qy+$qs+38, 24, $black, true, true);

    // footer
    imageline($img, 70, 852, 1530, 852, $gold);
    card_text($img, '● ' . mb_substr((string)($d['city'] ?? 'Birgunj, Nepal'), 0, 26), 70, 932, 30, $white, false);
    imagefilledpolygon($img, [585,878, 1060,878, 1032,940, 557,940], $orange);
    card_text($img, 'ONE CLUB • ONE FAMILY', 808, 922, 29, $white, true, true);
    card_text($img, 'Club President', 1215, 922, 24, $goldL, false, true);
    card_text($img, 'GENUINE MEMBER', 1440, 922, 22, $goldL, true, true);
    card_text($img, 'brishab7.github.io/Bfc', 1440, 954, 20, $cream, false, true);

    $dir = dirname($dest);
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $ok = imagepng($img, $dest);
    imagedestroy($img);
    return (bool)$ok;
}

/** Email the approved member their card PNG (Gmail SMTP when configured). */
function send_member_card_email(string $to, string $name, array $d, ?string $pngPath): bool {
    $bodyText = "Namaste {$name},\n\n"
        . "Congratulations! Your Birgunj All Stars Fan Club membership is approved.\n\n"
        . "Member ID: {$d['code']}\nMembership: {$d['type']}\nValid till: {$d['valid']}\n\n"
        . "Your premium member card photo is attached with this email. "
        . "The QR code on the card opens your member details on our website, so anyone can verify your card is genuine. "
        . "You can also download it any time from your member dashboard.\n\n"
        . "One Club. One Family.\nBirgunj All Stars Fan Club\n"
        . "Fan club Instagram: https://www.instagram.com/birgunj_as_fc_fanclub\n"
        . "Main club Instagram: https://www.instagram.com/birgunjallstarsfc\n";
    return send_site_email($to, 'Welcome to Birgunj All Stars Fan Club — your member card', $bodyText,
        ($pngPath && is_file($pngPath)) ? $pngPath : null);
}

/** Add card columns to older installs (safe to call repeatedly). */
function ensure_card_columns(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;
    $cols = [
        'contact_email' => "VARCHAR(190) NULL",
        'membership_type' => "VARCHAR(40) NOT NULL DEFAULT 'Premium Member'",
        'photo_path' => "VARCHAR(255) NULL",
        'member_code' => "VARCHAR(30) NULL",
        'valid_till' => "DATE NULL",
        'card_path' => "VARCHAR(255) NULL",
        'card_emailed_at' => "DATETIME NULL",
        'verify_token' => "VARCHAR(64) NULL",
    ];
    try {
        $existing = $pdo->query("SHOW COLUMNS FROM membership_applications")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($cols as $name => $def) {
            if (!in_array($name, $existing, true)) {
                try { $pdo->exec("ALTER TABLE membership_applications ADD COLUMN {$name} {$def}"); }
                catch (Throwable $e) { /* column may be added by migration instead */ }
            }
        }
    } catch (Throwable $e) { /* fresh schema already has the columns */ }
}
