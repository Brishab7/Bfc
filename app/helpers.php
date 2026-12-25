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
