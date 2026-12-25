<?php
function e($value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function url(string $path=''): string {
    $base = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
    if ($base === '/') $base = '';
    return $base . '/' . ltrim($path, '/');
}
function redirect(string $path): never { header('Location: '.url($path)); exit; }
function csrf_token(): string {
    if (empty($_SESSION['_csrf'])) $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['_csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="'.e(csrf_token()).'">'; }
function verify_csrf(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals($_SESSION['_csrf'] ?? '', $_POST['_csrf'] ?? '')) {
        http_response_code(419); exit('Invalid request token. Refresh and try again.');
    }
}
function user(): ?array { return $_SESSION['user'] ?? null; }
function require_login(): void { if (!user()) redirect('login'); }
function require_admin(): void { if (!user() || !in_array(user()['role'], ['admin','editor'], true)) { http_response_code(403); exit('Access denied'); } }
function flash(string $key, ?string $value=null): ?string {
    if ($value !== null) { $_SESSION['_flash'][$key]=$value; return null; }
    $v=$_SESSION['_flash'][$key] ?? null; unset($_SESSION['_flash'][$key]); return $v;
}
function setting(PDO $pdo, string $key, string $default=''): string {
    $q=$pdo->prepare('SELECT setting_value FROM settings WHERE setting_key=?'); $q->execute([$key]);
    return (string)($q->fetchColumn() ?: $default);
}
function lang(): string {
    $allowed=['en','ne','bho','mai'];
    if (isset($_GET['lang']) && in_array($_GET['lang'],$allowed,true)) {
        $_SESSION['lang']=$_GET['lang'];
    }
    return $_SESSION['lang'] ?? 'en';
}
function t(string $key): string {
    static $dicts=[];
    $l=lang();
    foreach (array_unique([$l,'en']) as $code) {
        if (!isset($dicts[$code])) {
            $file=BASE_PATH.'/languages/'.$code.'.php';
            $dicts[$code]=is_file($file) ? require $file : [];
        }
    }
    return $dicts[$l][$key] ?? ($dicts['en'][$key] ?? $key);
}
function slugify(string $s): string {
    $s=strtolower(trim($s)); $s=preg_replace('/[^a-z0-9]+/','-',$s);
    return trim($s,'-') ?: bin2hex(random_bytes(4));
}
function excerpt(string $s,int $n=150): string { return mb_strlen($s)>$n ? mb_substr($s,0,$n).'…' : $s; }
function is_post(): bool { return $_SERVER['REQUEST_METHOD']==='POST'; }

/** Premium member card HTML (black / orange / gold) for the dashboard. */
function render_member_card(array $d): string {
    $name = e($d['name'] ?? 'Your Name');
    $code = e($d['code'] ?? 'BAAS-' . date('Y') . '-001');
    $type = e($d['type'] ?? 'Premium Member');
    $valid = e($d['valid'] ?? ('31 Dec ' . (date('Y') + 1)));
    $city = e($d['city'] ?? 'Birgunj, Nepal');
    $badge = e(strtoupper(trim(str_replace('Member', '', $d['type'] ?? 'Premium'))));
    $photo = !empty($d['photo_url'])
        ? '<img src="' . e($d['photo_url']) . '" alt="">'
        : '<span>&#9917;</span>';
    return <<<HTML
<div class="member-card">
  <span class="mc-stripes" aria-hidden="true"></span><span class="mc-stadium" aria-hidden="true"></span>
  <div class="mc-head">
    <svg class="mc-crest" viewBox="0 0 160 160" aria-hidden="true">
      <circle cx="80" cy="80" r="78" fill="#ff5a00"/>
      <circle cx="80" cy="80" r="58" fill="#0a0a0a" stroke="#d9a441" stroke-width="2.5"/>
      <circle cx="80" cy="80" r="40" fill="none" stroke="#d9a441" stroke-width="1.6"/>
      <defs><path id="crestTopD" d="M28 80 A52 52 0 0 1 132 80"/><path id="crestBotD" d="M34 88 A48 48 0 0 0 126 88"/></defs>
      <text font-family="Arial" font-weight="bold" font-size="16.5" letter-spacing="3.5" fill="#ffffff"><textPath href="#crestTopD" startOffset="50%" text-anchor="middle">BIRGUNJ</textPath></text>
      <text font-family="Arial" font-weight="bold" font-size="15" letter-spacing="4" fill="#ffffff"><textPath href="#crestBotD" startOffset="50%" text-anchor="middle">ALL STARS</textPath></text>
      <g fill="#e8c877"><path d="M80 52 L96 64 H64 Z"/><rect x="70" y="64" width="20" height="12"/><path d="M62 76 L98 76 L104 88 H56 Z"/><rect x="52" y="88" width="12" height="26"/><path d="M50 88 L58 76 L66 88 Z"/><rect x="96" y="88" width="12" height="26"/><path d="M94 88 L102 76 L110 88 Z"/><path d="M64 114 V100 a16 13 0 0 1 32 0 V114 Z" fill="#0a0a0a"/></g>
    </svg>
    <div class="mc-title">
      <p class="mc-kicker">FOOTBALL &middot; PASSION &middot; OUR CITY</p>
      <p class="mc-name1">BIRGUNJ</p><p class="mc-name2">ALL STARS</p>
      <p class="mc-fanclub"><span></span>FAN CLUB<span></span></p>
      <p class="mc-tagline">Together We Support, Forever We Roar!</p>
    </div>
    <div class="mc-badge"><span class="mc-crown">&#9819;</span><b>{$badge}<br>MEMBER</b><span class="mc-stars">&#9733; &#9733; &#9733;</span></div>
  </div>
  <div class="mc-body">
    <div class="mc-photo">{$photo}</div>
    <dl class="mc-details">
      <div><dt>MEMBER NAME</dt><dd>{$name}</dd></div>
      <div><dt>MEMBER ID</dt><dd>{$code}</dd></div>
      <div><dt>MEMBERSHIP TYPE</dt><dd class="gold">{$type}</dd></div>
      <div><dt>VALID TILL</dt><dd>{$valid}</dd></div>
    </dl>
    <div class="mc-flag" aria-hidden="true"><span>&#9733;<br>BIRGUNJ<br>ALL STARS</span></div>
  </div>
  <div class="mc-foot">
    <div class="mc-city"><span>&#128205; <b>{$city}</b></span></div>
    <div class="mc-banner">ONE CLUB &middot; ONE FAMILY</div>
    <div class="mc-sign"><span class="mc-sig">Brishab</span><small>Club President</small></div>
    <div class="mc-qr"><img src="' . e(url('assets/join-qr.svg')) . '" alt="QR code to join the fan club"><small>SCAN TO<br>JOIN OUR CLUB</small></div>
  </div>
</div>
HTML;
}
