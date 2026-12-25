<?php
declare(strict_types=1);
$error=''; $done=false;
$alreadyInstalled = is_file(__DIR__.'/config/database.php');
if ($_SERVER['REQUEST_METHOD']==='POST' && !$alreadyInstalled) {
 try {
  $host=trim($_POST['host']??'127.0.0.1'); $port=(int)($_POST['port']??3306);
  $dbname=trim($_POST['dbname']??''); $dbuser=trim($_POST['dbuser']??''); $dbpass=$_POST['dbpass']??'';
  $admin=trim($_POST['admin_name']??'Birgunj All Stars Fan Club'); $email=strtolower(trim($_POST['admin_email']??'birgunjallstarfanclub@gmail.com')); $appPass=preg_replace('/\s+/','',$_POST['gmail_app_password']??''); $pass=$_POST['admin_password']??'';
  if (!preg_match('/^[A-Za-z0-9_]+$/',$dbname) || !$dbuser || !$admin || !filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($pass)<10) throw new RuntimeException('Complete all fields. Admin password must be at least 10 characters.');
  $pdo=new PDO("mysql:host=$host;port=$port;charset=utf8mb4",$dbuser,$dbpass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
  $pdo->exec("CREATE DATABASE IF NOT EXISTS `".str_replace('`','',$dbname)."` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
  $pdo->exec("USE `".str_replace('`','',$dbname)."`");
  $schema=file_get_contents(__DIR__.'/database/schema.sql');
  foreach (array_filter(array_map('trim',explode(';',$schema))) as $sql) $pdo->exec($sql);
  $hash=password_hash($pass,PASSWORD_DEFAULT);
  $q=$pdo->prepare("INSERT INTO users(name,email,password_hash,role) VALUES(?,?,?,'admin') ON DUPLICATE KEY UPDATE name=VALUES(name),password_hash=VALUES(password_hash),role='admin',status='active'");
  $q->execute([$admin,$email,$hash]);
  $config="<?php\nreturn ".var_export(['host'=>$host,'port'=>$port,'database'=>$dbname,'username'=>$dbuser,'password'=>$dbpass],true).";\n";
  if (!is_dir(__DIR__.'/config')) mkdir(__DIR__.'/config',0755,true);
  file_put_contents(__DIR__.'/config/database.php',$config);
  @chmod(__DIR__.'/config/database.php',0640);
  if ($appPass!=='') {
   $mail=['from_email'=>'birgunjallstarfanclub@gmail.com','from_name'=>'Birgunj All Stars Fan Club','smtp_host'=>'smtp.gmail.com','smtp_port'=>465,'smtp_user'=>'birgunjallstarfanclub@gmail.com','smtp_pass'=>$appPass];
   file_put_contents(__DIR__.'/config/mail.php',"<?php\nreturn ".var_export($mail,true).";\n");
   @chmod(__DIR__.'/config/mail.php',0600);
  }
  $done=true;
 } catch(Throwable $e) { $error='Installation failed. Check the database host, port, name, username and password, then try again.'; }
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Install Fan Club</title><link rel="icon" href="assets/favicon.svg" type="image/svg+xml"><link rel="stylesheet" href="assets/style.css?v=22"></head><body class="install"><main class="install-card"><span class="club-logo" style="width:92px;height:92px" role="img" aria-label="Birgunj All Stars Fan Club logo"></span><span class="eyebrow">SETUP WIZARD</span><h1>Birgunj All Stars Fan Club</h1><p>Database connect gara, admin account birgunjallstarfanclub@gmail.com bata bancha.</p>
<?php if($alreadyInstalled && !$done): ?><div class="notice">This site is already installed. Delete <b>install.php</b> from the server now. To reinstall, remove <b>config/database.php</b> first.</div><?php elseif($done): ?><div class="notice success">Installation successful. Delete <b>install.php</b> now, then open your website and sign in.</div><?php else: ?>
<?php if($error): ?><div class="notice"><?=htmlspecialchars($error,ENT_QUOTES,'UTF-8')?></div><?php endif; ?>
<form method="post"><h3>Database</h3><div class="grid2"><label>Host<input name="host" value="127.0.0.1" required></label><label>Port<input name="port" type="number" value="3306" required></label></div><label>Database name<input name="dbname" required></label><label>Database username<input name="dbuser" required></label><label>Database password<input name="dbpass" type="password"></label><hr><h3>Administrator</h3><label>Full name<input name="admin_name" value="Birgunj All Stars Fan Club" required></label><label>Admin email<input name="admin_email" type="email" value="birgunjallstarfanclub@gmail.com" required></label><label>Password (minimum 10 characters)<input name="admin_password" type="password" minlength="10" required></label><hr><h3>Email / OTP (Gmail)</h3><label>Gmail App Password — birgunjallstarfanclub@gmail.com (optional, pachi Admin &gt; Settings bata pani halna milchha)<input name="gmail_app_password" type="password" placeholder="xxxx xxxx xxxx xxxx"></label><p>App Password halepachi admin OTP, member OTP ra card email sabai tyahi Gmail bata janchha.</p><button class="btn primary">Install platform</button></form><?php endif; ?></main></body></html>
