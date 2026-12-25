<?php
require __DIR__.'/app/bootstrap.php';
require __DIR__.'/app/mail.php';
require __DIR__.'/app/card.php';
require __DIR__.'/app/players.php';
require __DIR__.'/app/v2.php';
ensure_v2($pdo);
verify_csrf();
$path=trim(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH),'/');
$base=trim(dirname($_SERVER['SCRIPT_NAME']),'/'); if($base && str_starts_with($path,$base)) $path=trim(substr($path,strlen($base)),'/');
$path=$path ?: 'home';
if ($path==='logout') {
 $_SESSION=[]; $params=session_get_cookie_params();
 setcookie(session_name(),'',time()-42000,$params['path'],$params['domain'],$params['secure'],$params['httponly']);
 session_destroy(); redirect('home');
}
if ($path==='register' && is_post()) {
 $name=trim($_POST['name']??''); $email=strtolower(trim($_POST['email']??'')); $phone=trim($_POST['phone']??''); $pass=$_POST['password']??'';
 if (!$name || mb_strlen($name)>120 || !filter_var($email,FILTER_VALIDATE_EMAIL) || mb_strlen($phone)>30 || strlen($pass)<10 || strlen($pass)>200) flash('error','Enter a valid name/email and a password of at least 10 characters.');
 else {
  $q=$pdo->prepare('SELECT id FROM users WHERE email=?'); $q->execute([$email]);
  if ($q->fetch()) { flash('error','This email already has an account. Please sign in.'); redirect('login'); }
  if (smtp_configured() && setting($pdo,'otp_register','1')==='1') {
   $_SESSION['_pending_register']=['name'=>$name,'email'=>$email,'phone'=>$phone,'password_hash'=>password_hash($pass,PASSWORD_DEFAULT)];
   if (otp_send($email,'register')) { flash('success','Verification code sent to '.$email.'. Enter it to finish creating your account.'); redirect('verify-otp'); }
   flash('error','Could not send verification email. Please try again or contact the fan club.');
  } else {
   try { $q=$pdo->prepare('INSERT INTO users(name,email,phone,password_hash) VALUES(?,?,?,?)'); $q->execute([$name,$email,$phone,password_hash($pass,PASSWORD_DEFAULT)]); flash('success','Account created. You can now sign in.'); redirect('login'); }
   catch(PDOException $e) { flash('error','That email address is already registered. Please sign in.'); redirect('login'); }
  }
 }
}
if ($path==='verify-otp' && is_post()) {
 $code=$_POST['otp']??'';
 if (!empty($_SESSION['_pending_register'])) {
  if (otp_verify($code,'register')) {
   $r=$_SESSION['_pending_register']; unset($_SESSION['_pending_register']);
   try { $q=$pdo->prepare('INSERT INTO users(name,email,phone,password_hash) VALUES(?,?,?,?)'); $q->execute([$r['name'],$r['email'],$r['phone'],$r['password_hash']]); flash('success','Email verified. Account created — now sign in.'); redirect('login'); }
   catch(PDOException $e) { flash('error','That email address is already registered. Please sign in.'); redirect('login'); }
  }
  flash('error','Wrong or expired code. Check your email and try again.');
 } elseif (!empty($_SESSION['_pending_admin'])) {
  if (otp_verify($code,'admin')) {
   $u=$_SESSION['_pending_admin']; unset($_SESSION['_pending_admin']);
   session_regenerate_id(true); $_SESSION['_csrf']=bin2hex(random_bytes(32)); $_SESSION['user']=$u;
   flash('success','Admin verified. Welcome back.'); redirect('admin');
  }
  flash('error','Wrong or expired code. Check your email and try again.');
 } else { flash('error','No verification in progress. Please sign in again.'); redirect('login'); }
}
if ($path==='resend-otp' && is_post()) {
 if (!empty($_SESSION['_pending_register'])) {
  $email=$_SESSION['_pending_register']['email'];
  flash(otp_send($email,'register')?'success':'error', 'New verification code sent to '.$email.'.');
  redirect('verify-otp');
 }
 if (!empty($_SESSION['_pending_admin'])) {
  $email=$_SESSION['_pending_admin']['email'];
  flash(otp_send($email,'admin')?'success':'error', 'New admin verification code sent to '.$email.'.');
  redirect('verify-otp');
 }
 redirect('login');
}
if ($path==='login' && is_post()) {
 $email=strtolower(trim($_POST['email']??'')); $pass=$_POST['password']??'';
 $lockedUntil=(int)($_SESSION['login_locked_until']??0);
 if ($lockedUntil>time()) { flash('error','Too many failed attempts. Please wait a few minutes and try again.'); redirect('login'); }
 $q=$pdo->prepare("SELECT * FROM users WHERE email=? AND status='active'"); $q->execute([$email]); $u=$q->fetch();
 if($u && password_verify($pass,$u['password_hash'])) { unset($_SESSION['login_attempts'],$_SESSION['login_locked_until']); unset($u['password_hash']);
  if ($u['role']!=='member' && smtp_configured() && setting($pdo,'otp_admin','0')==='1') {
   $_SESSION['_pending_admin']=$u;
   if (otp_send($u['email'],'admin')) { flash('success','Admin verification code sent to '.$u['email'].'. Enter it to open the admin panel.'); redirect('verify-otp'); }
   unset($_SESSION['_pending_admin']); flash('error','Could not send admin verification email. Check Gmail SMTP settings.');
  } else {
   session_regenerate_id(true); $_SESSION['_csrf']=bin2hex(random_bytes(32)); $_SESSION['user']=$u;
   if (false) flash('error','Security setup pending: add Gmail SMTP App Password in Admin > Settings. After that, admin login will ask OTP every time and new members will verify by email.');
   redirect($u['role']==='member'?'dashboard':'admin');
  }
 }
 $_SESSION['login_attempts']=(int)($_SESSION['login_attempts']??0)+1;
 if ($_SESSION['login_attempts']>=5) { $_SESSION['login_locked_until']=time()+300; $_SESSION['login_attempts']=0; }
 try{$q=$pdo->prepare('INSERT INTO login_attempts(email,ip,success) VALUES(?,?,0)');$q->execute([$email,$_SERVER['REMOTE_ADDR']??'']);}catch(Throwable $e){} flash('error','Invalid email or password.');
}
if ($path==='membership' && is_post()) {
 require_login(); ensure_card_columns($pdo);
 $city=mb_substr(trim($_POST['city']??''),0,100); $reason=mb_substr(trim($_POST['reason']??''),0,2000);
 $contactEmail=strtolower(trim($_POST['contact_email']??'')) ?: (user()['email'] ?? '');
 $mtype='One Year Member';
 if (!filter_var($contactEmail,FILTER_VALIDATE_EMAIL)) { flash('error','Enter a valid email — your member card will be sent there after approval.'); redirect('dashboard'); }
 $q=$pdo->prepare("SELECT COUNT(*) FROM membership_applications WHERE user_id=? AND status='pending'"); $q->execute([user()['id']]);
 if ((int)$q->fetchColumn()>0) { flash('error','You already have a pending membership application.'); redirect('dashboard'); }
 $photoPath=null;
 if (!empty($_FILES['photo']['tmp_name']) && ($_FILES['photo']['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_OK) {
  if (($_FILES['photo']['size']??0) > 5*1024*1024) { flash('error','Photo must be under 5MB.'); redirect('dashboard'); }
  $mime=mime_content_type($_FILES['photo']['tmp_name']);
  $ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime] ?? null;
  if (!$ext) { flash('error','Photo must be JPG, PNG or WebP.'); redirect('dashboard'); }
  $dir=BASE_PATH.'/uploads/members'; if (!is_dir($dir)) mkdir($dir,0755,true);
  $file='member-'.user()['id'].'-'.bin2hex(random_bytes(6)).'.'.$ext;
  if (move_uploaded_file($_FILES['photo']['tmp_name'],$dir.'/'.$file)) $photoPath='uploads/members/'.$file;
 }
 try {
  $q=$pdo->prepare("INSERT INTO membership_applications(user_id,city,reason,contact_email,membership_type,photo_path) VALUES(?,?,?,?,?,?)");
  $q->execute([user()['id'],$city,$reason,$contactEmail,$mtype,$photoPath]);
 } catch (Throwable $e) {
  $q=$pdo->prepare("INSERT INTO membership_applications(user_id,city,reason) VALUES(?,?,?)");
  $q->execute([user()['id'],$city,$reason]);
 }
 flash('success','Membership application submitted. After admin approval, your premium card photo will be emailed to '.$contactEmail.'.');
 redirect('dashboard');
}
if ($path==='poll-vote' && is_post()) {
 require_login();
 $q=$pdo->prepare("SELECT COUNT(*) FROM polls WHERE id=? AND status='open'"); $q->execute([(int)($_POST['poll_id']??0)]);
 if ((int)$q->fetchColumn()===0) { flash('error','This poll is closed.'); redirect('community'); }
 $q=$pdo->prepare("INSERT INTO poll_votes(poll_id,user_id,choice) VALUES(?,?,?)");
 try {$q->execute([(int)($_POST['poll_id']??0),user()['id'],($_POST['choice']??'A')==='B'?'B':'A']); flash('success','Your vote has been recorded.');}
 catch(Throwable $e){flash('error','You may have already voted, or this poll is closed.');} redirect('community');
}
if ($path==='prediction' && is_post()) {
 require_login(); $mid=(int)($_POST['match_id']??0); $h=max(0,min(20,(int)($_POST['home_score']??0))); $a=max(0,min(20,(int)($_POST['away_score']??0)));
 $q=$pdo->prepare("SELECT kickoff_at,status FROM matches WHERE id=?"); $q->execute([$mid]); $m=$q->fetch();
 if($m && $m['status']==='upcoming' && (!$m['kickoff_at'] || strtotime($m['kickoff_at'])>time())) {
  $q=$pdo->prepare("INSERT INTO predictions(match_id,user_id,home_score,away_score) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE home_score=VALUES(home_score),away_score=VALUES(away_score)");
  $q->execute([$mid,user()['id'],$h,$a]); flash('success','Prediction saved.');
 } else flash('error','Predictions are closed for this match.');
 redirect('matches');
}
if ($path==='admin-save' && is_post()) {
 require_admin();
 $kind=$_POST['kind']??'news'; $title=mb_substr(trim($_POST['title']??''),0,220); $body=trim($_POST['body']??'');
 $dt=function($v){ $v=trim((string)($v??'')); if($v==='') return null; $ts=strtotime($v); return $ts?date('Y-m-d H:i:s',$ts):null; };
 if($title==='') { flash('error','Title is required.'); redirect('admin'); }
 if($kind==='match') {
  $status=in_array($_POST['status']??'', ['upcoming','live','completed'], true)?$_POST['status']:'upcoming';
  $q=$pdo->prepare("INSERT INTO matches(opponent,competition,venue,kickoff_at,status) VALUES(?,?,?,?,?)");
  $q->execute([mb_substr($title,0,150),mb_substr(trim($_POST['competition']??''),0,150),mb_substr(trim($_POST['venue']??''),0,180),$dt($_POST['kickoff_at']??null),$status]);
 } elseif($kind==='poll') {
  $oa=mb_substr(trim($_POST['option_a']??''),0,150); $ob=mb_substr(trim($_POST['option_b']??''),0,150);
  if($oa===''||$ob==='') { flash('error','Both poll options are required.'); redirect('admin'); }
  $q=$pdo->prepare("INSERT INTO polls(question,option_a,option_b) VALUES(?,?,?)"); $q->execute([mb_substr($title,0,240),$oa,$ob]);
 } else {
  if($body==='') { flash('error','Body text is required for news and events.'); redirect('admin'); }
  $type=$kind==='event'?'event':'news'; $slug=slugify($title).'-'.bin2hex(random_bytes(2));
  $imagePath=null;
  if (!empty($_FILES['photo']['tmp_name']) && ($_FILES['photo']['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_OK) {
   $photoError=null;
   if (($_FILES['photo']['size']??0) > 8*1024*1024) $photoError='Photo 8MB bhanda thulo bhayo';
   $mime=mime_content_type($_FILES['photo']['tmp_name']);
   $ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif'][$mime] ?? null;
   if (!$ext && !$photoError) $photoError='Photo JPG/PNG/WebP matra milchha';
   if (!$photoError) {
    $dir=BASE_PATH.'/uploads/posts'; if (!is_dir($dir)) mkdir($dir,0755,true);
    $file=$type.'-'.bin2hex(random_bytes(6)).'.'.$ext;
    if (move_uploaded_file($_FILES['photo']['tmp_name'],$dir.'/'.$file)) $imagePath='uploads/posts/'.$file;
    else $photoError='Photo upload fail bhayo (uploads permission)';
   }
   if ($photoError) $GLOBALS['_photo_warning']=$photoError;
  }
  try {
   $q=$pdo->prepare("INSERT INTO posts(title,slug,body,type,status,event_date,created_by,image_path) VALUES(?,?,?,?,?,?,?,?)");
   $q->execute([$title,$slug,$body,$type,'published',$type==='event'?$dt($_POST['event_date']??null):null,user()['id'],$imagePath]);
  } catch (Throwable $e) {
   $q=$pdo->prepare("INSERT INTO posts(title,slug,body,type,status,event_date,created_by) VALUES(?,?,?,?,?,?,?)");
   $q->execute([$title,$slug,$body,$type,'published',$type==='event'?$dt($_POST['event_date']??null):null,user()['id']]);
  }
 }
 flash(!empty($GLOBALS['_photo_warning'])?'error':'success', !empty($GLOBALS['_photo_warning']) ? ('News saved, tara photo aayena: '.$GLOBALS['_photo_warning'].'. Admin > News bata feri photo halna milchha.') : 'Content saved.'); redirect('admin?page='.(['news'=>'news','event'=>'events','match'=>'matches','poll'=>'polls'][$kind]??'overview'));
}
if (($path==='admin-membership' || $path==='admin-resend-card') && is_post()) {
 require_admin(); ensure_card_columns($pdo);
 $appId=(int)($_POST['application_id']??0);
 $decision=$path==='admin-resend-card' ? 'approved' : (($_POST['decision']??'')==='approved'?'approved':'rejected');
 if ($decision==='rejected') {
  $q=$pdo->prepare("UPDATE membership_applications SET status='rejected',reviewed_by=? WHERE id=?");
  $q->execute([user()['id'],$appId]); flash('success','Application rejected.'); redirect('admin?page=memberships');
 }
 $q=$pdo->prepare("SELECT a.*,u.name,u.email AS user_email FROM membership_applications a JOIN users u ON u.id=a.user_id WHERE a.id=?");
 $q->execute([$appId]); $app=$q->fetch();
 if (!$app) { flash('error','Application not found.'); redirect('admin'); }
 $code=$app['member_code'] ?: sprintf('BAAS-%s-%03d',date('Y'),$appId);
 $validTill=$app['valid_till'] ?: (date('Y')+1).'-12-31';
 $type=$app['membership_type'] ?? 'Premium Member';
 $to=$app['contact_email'] ?: $app['user_email'];
 $token=$app['verify_token'] ?? null; if (!$token) $token=bin2hex(random_bytes(16));
 $cardData=['name'=>$app['name'],'code'=>$code,'type'=>$type,'verify_url'=>member_verify_url($code,$token),
   'valid'=>date('d M Y',strtotime($validTill)),'city'=>$app['city'] ?: 'Birgunj, Nepal',
   'photo'=>!empty($app['photo_path']) ? BASE_PATH.'/'.$app['photo_path'] : null];
 $cardRel='uploads/cards/'.$code.'.png';
 $generated=generate_member_card_png($cardData,BASE_PATH.'/'.$cardRel);
 $sent=send_member_card_email($to,$app['name'],$cardData,$generated ? BASE_PATH.'/'.$cardRel : null);
 try {
  $q=$pdo->prepare("UPDATE membership_applications SET status='approved',reviewed_by=?,member_code=?,valid_till=?,card_path=?,card_emailed_at=?,verify_token=? WHERE id=?");
  $q->execute([user()['id'],$code,$validTill,$generated?$cardRel:null,$sent?date('Y-m-d H:i:s'):null,$token,$appId]);
 } catch (Throwable $e) {
  $q=$pdo->prepare("UPDATE membership_applications SET status='approved',reviewed_by=? WHERE id=?");
  $q->execute([user()['id'],$appId]);
 }
 if ($sent) flash('success','Approved. Premium card photo emailed to '.$to.'.');
 elseif ($generated) flash('error','Approved and card generated, but email could not be sent. Check Admin > Settings Gmail SMTP, then use Resend card email. Member can also download from dashboard.');
 else flash('error','Approved, but card image could not be generated (GD missing on server) and email was not sent with attachment. Enable GD, then Resend.');
 redirect('admin?page=memberships');
}
if ($path==='card-download') {
 require_login(); ensure_card_columns($pdo);
 $q=$pdo->prepare("SELECT a.*,u.name FROM membership_applications a JOIN users u ON u.id=a.user_id WHERE a.user_id=? AND a.status='approved' ORDER BY a.id DESC LIMIT 1");
 $q->execute([user()['id']]); $app=$q->fetch();
 if (!$app) { http_response_code(404); exit('No approved membership card yet.'); }
 $code=$app['member_code'] ?: sprintf('BAAS-%s-%03d',date('Y'),$app['id']);
 $rel=$app['card_path'] ?: 'uploads/cards/'.$code.'.png';
 $token=$app['verify_token'] ?? null;
 if (!$token) { $token=bin2hex(random_bytes(16)); try { $q=$pdo->prepare('UPDATE membership_applications SET verify_token=? WHERE id=?'); $q->execute([$token,$app['id']]); } catch (Throwable $e) {} }
 if (true) {
  generate_member_card_png(['name'=>$app['name'],'code'=>$code,'type'=>$app['membership_type']??'Premium Member','verify_url'=>member_verify_url($code,$token),
    'valid'=>date('d M Y',strtotime($app['valid_till'] ?: (date('Y')+1).'-12-31')),
    'city'=>$app['city'] ?: 'Birgunj, Nepal',
    'photo'=>!empty($app['photo_path']) ? BASE_PATH.'/'.$app['photo_path'] : null],BASE_PATH.'/'.$rel);
 }
 if (!is_file(BASE_PATH.'/'.$rel)) { http_response_code(500); exit('Card image could not be generated on this server (GD missing).'); }
 header('Content-Type: image/png');
 header('Content-Disposition: attachment; filename="birgunj-all-stars-fan-card.png"');
 readfile(BASE_PATH.'/'.$rel); exit;
}
if ($path==='admin-player-save' && is_post()) {
 require_admin(); ensure_players_table($pdo);
 $name=mb_substr(trim($_POST['name']??''),0,120);
 if ($name==='') { flash('error','Player name is required.'); redirect('admin'); }
 $photoPath=null;
 if (!empty($_FILES['photo']['tmp_name']) && ($_FILES['photo']['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_OK) {
  if (($_FILES['photo']['size']??0) > 8*1024*1024) { flash('error','Player photo must be under 8MB.'); redirect('admin'); }
  $mime=mime_content_type($_FILES['photo']['tmp_name']);
  $ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime] ?? null;
  if (!$ext) { flash('error','Player photo must be JPG, PNG or WebP.'); redirect('admin'); }
  $dir=BASE_PATH.'/uploads/players'; if (!is_dir($dir)) mkdir($dir,0755,true);
  $file='player-'.bin2hex(random_bytes(6)).'.'.$ext;
  if (move_uploaded_file($_FILES['photo']['tmp_name'],$dir.'/'.$file)) $photoPath='uploads/players/'.$file;
 }
 $q=$pdo->prepare("INSERT INTO players(name,position,shirt_number,country,photo_path,sort_order) VALUES(?,?,?,?,?,?)");
 $q->execute([$name,mb_substr(trim($_POST['position']??''),0,80),mb_substr(trim($_POST['shirt_number']??''),0,10),
   mb_substr(trim($_POST['country']??''),0,80),$photoPath,(int)($_POST['sort_order']??0)]);
 flash('success','Player added. Homepage spotlight slider now includes '.$name.'.');
 redirect('admin?page=players');
}
if ($path==='admin-player-delete' && is_post()) {
 require_admin(); ensure_players_table($pdo);
 $q=$pdo->prepare("DELETE FROM players WHERE id=?"); $q->execute([(int)($_POST['player_id']??0)]);
 flash('success','Player removed from squad.'); redirect('admin?page=players');
}
if ($path==='admin-player-toggle' && is_post()) {
 require_admin(); ensure_players_table($pdo);
 $q=$pdo->prepare("UPDATE players SET is_active=1-is_active WHERE id=?"); $q->execute([(int)($_POST['player_id']??0)]);
 flash('success','Player visibility updated.'); redirect('admin?page=players');
}
if ($path==='admin-settings' && is_post()) {
 require_admin();
 $cur=mail_config();
 $pass=trim($_POST['smtp_pass']??'');
 $cfg=[
  'from_email'=>'birgunjallstarfanclub@gmail.com',
  'from_name'=>'Birgunj All Stars Fan Club',
  'smtp_host'=>'smtp.gmail.com',
  'smtp_port'=>465,
  'smtp_user'=>strtolower(trim($_POST['smtp_user']??'birgunjallstarfanclub@gmail.com')),
  'smtp_pass'=>$pass!=='' ? preg_replace('/\s+/','',$pass) : ($cur['smtp_pass'] ?? ''),
 ];
 $dir=BASE_PATH.'/config'; if (!is_dir($dir)) mkdir($dir,0755,true);
 $written=@file_put_contents($dir.'/mail.php',"<?php\nreturn ".var_export($cfg,true).";\n");
 if ($written===false) { flash('error','Could not save settings. config folder must be writable.'); redirect('admin?page=settings'); }
 @chmod($dir.'/mail.php',0600);
 if (!empty($_POST['test_email'])) {
  $to=strtolower(trim($_POST['test_email']));
  $sent=send_site_email($to,'Test email — Birgunj All Stars Fan Club',"Namaste,\n\nGmail SMTP is working. Member cards and verification codes will be sent from birgunjallstarfanclub@gmail.com.\n\nOne Club. One Family.\n");
  flash($sent?'success':'error', $sent ? 'Settings saved. Test email sent to '.$to.'.' : 'Settings saved, but test email failed. Check the Gmail App Password (16 characters, no spaces needed) and that 2-Step Verification is on for birgunjallstarfanclub@gmail.com.');
 } else {
  flash('success','Email settings saved. Admin OTP and member email verification are now active.');
 }
 redirect('admin?page=settings');
}
if ($path==='sitemap.xml') {
 header('Content-Type: application/xml; charset=UTF-8');
 $scheme=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')?'https':'http'; $host=$_SERVER['HTTP_HOST']??'localhost';
 echo '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
 foreach(['home','news','matches','squad','events','gallery','directory','forum','leaderboard','standings','shop'] as $u){
  echo '<url><loc>'.htmlspecialchars($scheme.'://'.$host.url($u),ENT_XML1).'</loc></url>';
 }
 try{ foreach($pdo->query("SELECT slug FROM posts WHERE status='published'") as $r){
  echo '<url><loc>'.htmlspecialchars($scheme.'://'.$host.url('article/'.$r['slug']),ENT_XML1).'</loc></url>'; } }catch(Throwable $e){}
 echo '</urlset>'; exit;
}
if ($path==='robots.txt') {
 header('Content-Type: text/plain');
 $scheme=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')?'https':'http'; $host=$_SERVER['HTTP_HOST']??'localhost';
 echo "User-agent: *\nAllow: /\nDisallow: /admin\nDisallow: /dashboard\nSitemap: {$scheme}://{$host}".url('sitemap.xml')."\n"; exit;
}
if ($path==='forgot' && is_post()) {
 $email=strtolower(trim($_POST['email']??''));
 $q=$pdo->prepare('SELECT id FROM users WHERE email=?'); $q->execute([$email]);
 if ($q->fetch() && smtp_configured()) { $_SESSION['_pending_reset']=$email; otp_send($email,'reset'); flash('success','Password reset code sent to '.$email.'.'); redirect('reset-password'); }
 flash('error', smtp_configured() ? 'No account found with that email.' : 'Email service not configured yet. Contact the fan club admin.');
 redirect('forgot');
}
if ($path==='reset-password' && is_post()) {
 $email=$_SESSION['_pending_reset']??''; $pass=$_POST['password']??'';
 if (!$email) redirect('forgot');
 if (strlen($pass)<10) { flash('error','Password must be at least 10 characters.'); redirect('reset-password'); }
 if (otp_verify($_POST['otp']??'','reset')) {
  $q=$pdo->prepare('UPDATE users SET password_hash=? WHERE email=?'); $q->execute([password_hash($pass,PASSWORD_DEFAULT),$email]);
  unset($_SESSION['_pending_reset']); activity_log($pdo,'password_reset',$email);
  flash('success','Password changed. Sign in with your new password.'); redirect('login');
 }
 flash('error','Wrong or expired code.'); redirect('reset-password');
}
if ($path==='forum-new' && is_post()) {
 require_login();
 $title=mb_substr(trim($_POST['title']??''),0,220); $body=mb_substr(trim($_POST['body']??''),0,5000);
 if ($title===''||$body==='') { flash('error','Title and message are required.'); redirect('forum'); }
 $dn=mb_substr(trim($_POST['display_name']??''),0,80)?:user()['name']; $q=$pdo->prepare('INSERT INTO forum_topics(user_id,display_name,title,body) VALUES(?,?,?,?)'); $q->execute([user()['id'],$dn,$title,$body]);
 add_points($pdo,(int)user()['id'],5); flash('success','Discussion posted. +5 fan points.'); redirect('forum');
}
if ($path==='forum-reply' && is_post()) {
 require_login();
 $tid=(int)($_POST['topic_id']??0); $body=mb_substr(trim($_POST['body']??''),0,3000);
 if ($tid&&$body!=='') { $dn=mb_substr(trim($_POST['display_name']??''),0,80)?:user()['name']; $q=$pdo->prepare('INSERT INTO forum_replies(topic_id,user_id,display_name,body) VALUES(?,?,?,?)'); $q->execute([$tid,user()['id'],$dn,$body]); add_points($pdo,(int)user()['id'],2); }
 redirect('forum?topic='.$tid);
}
if ($path==='comment' && is_post()) {
 require_login();
 $pid=(int)($_POST['post_id']??0); $body=mb_substr(trim($_POST['body']??''),0,2000);
 if ($pid&&$body!=='') { $q=$pdo->prepare('INSERT INTO comments(post_id,user_id,body) VALUES(?,?,?)'); $q->execute([$pid,user()['id'],$body]); add_points($pdo,(int)user()['id'],2); }
 $q=$pdo->prepare('SELECT slug FROM posts WHERE id=?'); $q->execute([$pid]); $slug=$q->fetchColumn();
 redirect($slug?'article/'.$slug:'news');
}
if ($path==='event-register' && is_post()) {
 require_login();
 $pid=(int)($_POST['post_id']??0); $code='EVT-'.strtoupper(bin2hex(random_bytes(4)));
 try { $q=$pdo->prepare('INSERT INTO event_registrations(post_id,user_id,checkin_code) VALUES(?,?,?)'); $q->execute([$pid,user()['id'],$code]); flash('success','Registered. Your check-in code: '.$code); }
 catch(Throwable $e){ flash('error','You are already registered for this event.'); }
 redirect('events');
}
if ($path==='profile-edit' && is_post()) {
 require_login();
 $name=mb_substr(trim($_POST['name']??''),0,120); $phone=mb_substr(trim($_POST['phone']??''),0,30); $bio=mb_substr(trim($_POST['bio']??''),0,500);
 if ($name!=='') { $q=$pdo->prepare('UPDATE users SET name=?,phone=?,bio=? WHERE id=?'); $q->execute([$name,$phone,$bio,user()['id']]);
  $_SESSION['user']['name']=$name; $_SESSION['user']['phone']=$phone; flash('success','Profile updated.'); }
 redirect('dashboard');
}
if ($path==='renew' && is_post()) {
 require_login(); ensure_card_columns($pdo);
 $q=$pdo->prepare("SELECT * FROM membership_applications WHERE user_id=? AND status='approved' ORDER BY id DESC LIMIT 1"); $q->execute([user()['id']]); $app=$q->fetch();
 if ($app) {
  $base=max(time(), strtotime($app['valid_till']?:'now')); $newValid=date('Y-m-d', strtotime('+1 year',$base));
  $q=$pdo->prepare("UPDATE membership_applications SET valid_till=?,card_status='active' WHERE id=?"); $q->execute([$newValid,$app['id']]);
  $q=$pdo->prepare('INSERT INTO membership_history(application_id,action,detail) VALUES(?,?,?)'); $q->execute([$app['id'],'renewed','Valid till '.$newValid]);
  notify_user($pdo,(int)user()['id'],'Membership renewed','Valid till '.$newValid);
  flash('success','Membership renewed till '.date('d M Y',strtotime($newValid)).'.');
 } else flash('error','No approved membership to renew.');
 redirect('dashboard');
}
if ($path==='admin-v2' && is_post()) {
 require_admin();
 $action=$_POST['action']??'';
 if ($action==='role') { if((user()['role']??'')!=='super_admin'){ http_response_code(403); exit('Access denied'); }
  $role=$_POST['role']??'member'; if (!isset(v2_roles()[$role])) $role='member';
  $q=$pdo->prepare('UPDATE users SET role=? WHERE id=? AND id<>?'); $q->execute([$role,(int)$_POST['user_id'],user()['id']]);
  activity_log($pdo,'role_change','user '.$_POST['user_id'].' -> '.$role); flash('success','Role updated.'); redirect('admin?page=accounts');
 }
 if ($action==='card-status') { require_can('memberships');
  $st=in_array($_POST['card_status']??'',['active','expired','suspended','revoked'],true)?$_POST['card_status']:'active';
  $q=$pdo->prepare('UPDATE membership_applications SET card_status=? WHERE id=?'); $q->execute([$st,(int)$_POST['application_id']]);
  $q=$pdo->prepare('INSERT INTO membership_history(application_id,action,detail) VALUES(?,?,?)'); $q->execute([(int)$_POST['application_id'],'card_status',$st]);
  activity_log($pdo,'card_status',$_POST['application_id'].' '.$st); flash('success','Card status updated.'); redirect('admin?page=memberships');
 }
 if ($action==='payment') { require_can('memberships');
  $q=$pdo->prepare('INSERT INTO payments(application_id,user_id,amount,method,reference,status) VALUES(?,?,?,?,?,?)');
  $q->execute([(int)($_POST['application_id']??0)?:null,(int)($_POST['user_id']??0)?:null,(float)($_POST['amount']??0),mb_substr(trim($_POST['method']??''),0,60),mb_substr(trim($_POST['reference']??''),0,120),'paid']);
  flash('success','Payment recorded.'); redirect('admin?page=memberships');
 }
 if ($action==='standing') { require_can('football');
  $q=$pdo->prepare('INSERT INTO standings(season,team,played,won,drawn,lost,goals_for,goals_against,points) VALUES(?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE played=VALUES(played),won=VALUES(won),drawn=VALUES(drawn),lost=VALUES(lost),goals_for=VALUES(goals_for),goals_against=VALUES(goals_against),points=VALUES(points)');
  $q->execute([mb_substr(trim($_POST['season']??''),0,40),mb_substr(trim($_POST['team']??''),0,150),(int)$_POST['played'],(int)$_POST['won'],(int)$_POST['drawn'],(int)$_POST['lost'],(int)$_POST['goals_for'],(int)$_POST['goals_against'],(int)$_POST['points']]);
  flash('success','Standings saved.'); redirect('admin?page=football');
 }
 if ($action==='match-event') { require_can('football');
  $q=$pdo->prepare('INSERT INTO match_events(match_id,minute,type,player_name,detail) VALUES(?,?,?,?,?)');
  $q->execute([(int)$_POST['match_id'],(int)($_POST['minute']??0)?:null,in_array($_POST['type']??'',['goal','assist','yellow','red','substitution','note'],true)?$_POST['type']:'note',mb_substr(trim($_POST['player_name']??''),0,120),mb_substr(trim($_POST['detail']??''),0,300)]);
  flash('success','Match event added.'); redirect('admin?page=football');
 }
 if ($action==='sponsor') { require_can('settings');
  $q=$pdo->prepare('INSERT INTO sponsors(name,website,tier) VALUES(?,?,?)'); $q->execute([mb_substr(trim($_POST['name']??''),0,150),mb_substr(trim($_POST['website']??''),0,255),mb_substr(trim($_POST['tier']??''),0,60)]);
  flash('success','Sponsor added.'); redirect('admin?page=shop');
 }
 if ($action==='merch') { require_can('settings');
  $q=$pdo->prepare('INSERT INTO merchandise(name,price,description) VALUES(?,?,?)'); $q->execute([mb_substr(trim($_POST['name']??''),0,180),(float)($_POST['price']??0),mb_substr(trim($_POST['description']??''),0,1000)]);
  flash('success','Merchandise added.'); redirect('admin?page=shop');
 }
 if ($action==='moderate') { require_can('moderation');
  $type=$_POST['target_type']??''; $id=(int)($_POST['target_id']??0);
  if ($type==='topic') $pdo->prepare("UPDATE forum_topics SET status='hidden' WHERE id=?")->execute([$id]);
  if ($type==='reply') $pdo->prepare("UPDATE forum_replies SET status='hidden' WHERE id=?")->execute([$id]);
  if ($type==='comment') $pdo->prepare("UPDATE comments SET status='hidden' WHERE id=?")->execute([$id]);
  activity_log($pdo,'moderate',$type.' '.$id); flash('success','Content hidden.'); redirect('admin?page=moderation');
 }
 if ($action==='seo-settings') { require_can('settings');
  foreach(['site_name','site_tagline','seo_description','fan_of_month','otp_register','otp_admin'] as $k){
   $q=$pdo->prepare('INSERT INTO settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
   $q->execute([$k,mb_substr(trim($_POST[$k]??''),0,500)]);
  }
  flash('success','Website settings saved.'); redirect('admin?page=settings');
 }
 if ($action==='delete-content') { require_can('content');
  $type=$_POST['target_type']??''; $id=(int)($_POST['target_id']??0);
  $tables=['post'=>'posts','topic'=>'forum_topics','comment'=>'comments','reply'=>'forum_replies','poll'=>'polls','match'=>'matches','player'=>'players'];
  if (isset($tables[$type]) && $id>0) {
   $pdo->prepare('DELETE FROM '.$tables[$type].' WHERE id=?')->execute([$id]);
   activity_log($pdo,'delete',$type.' '.$id); flash('success','Delete bhayo.');
  }
  redirect('admin?page='.($_POST['back']??'moderation'));
 }
 if ($action==='gallery-add') { require_can('content');
  $title=mb_substr(trim($_POST['title']??''),0,200);
  if (!empty($_FILES['media']['tmp_name']) && ($_FILES['media']['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_OK) {
   $mime=mime_content_type($_FILES['media']['tmp_name']);
   $map=['image/jpeg'=>['jpg','photo'],'image/png'=>['png','photo'],'image/webp'=>['webp','photo'],'video/mp4'=>['mp4','video'],'video/webm'=>['webm','video']];
   if (isset($map[$mime]) && ($_FILES['media']['size']??0) <= 40*1024*1024) {
    [$ext,$type]=$map[$mime]; $dir=__DIR__.'/uploads/gallery'; if(!is_dir($dir)) mkdir($dir,0755,true);
    $name=date('YmdHis').'-'.bin2hex(random_bytes(4)).'.'.$ext;
    if (move_uploaded_file($_FILES['media']['tmp_name'],$dir.'/'.$name)) {
     $pdo->prepare('INSERT INTO gallery_items(title,media_type,file_path) VALUES(?,?,?)')->execute([$title,$type,'uploads/gallery/'.$name]);
     flash('success','Gallery ma haliyo. Website ko Gallery page ma dekhchha.');
    } else flash('error','Upload fail bhayo, feri try gara.');
   } else flash('error','Photo (JPG/PNG/WebP) wa video (MP4/WebM) matra, 40MB bhitra.');
  } else flash('error','Photo wa video chhana.');
  redirect('admin?page=gallery');
 }
 if ($action==='gallery-delete') { require_can('content');
  $id=(int)($_POST['id']??0);
  $q=$pdo->prepare('SELECT file_path FROM gallery_items WHERE id=?'); $q->execute([$id]); $row=$q->fetch();
  if ($row) { @unlink(__DIR__.'/'.$row['file_path']); $pdo->prepare('DELETE FROM gallery_items WHERE id=?')->execute([$id]); }
  flash('success','Gallery item delete bhayo.'); redirect('admin?page=gallery');
 }
 if ($action==='ad') { require_can('settings');
  $imagePath=null;
  if (!empty($_FILES['photo']['tmp_name']) && ($_FILES['photo']['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_OK) {
   $mime=mime_content_type($_FILES['photo']['tmp_name']);
   $ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime] ?? null;
   if ($ext && ($_FILES['photo']['size']??0) <= 8*1024*1024) {
    $dir=BASE_PATH.'/uploads/ads'; if (!is_dir($dir)) mkdir($dir,0755,true);
    $file='ad-'.bin2hex(random_bytes(6)).'.'.$ext;
    if (move_uploaded_file($_FILES['photo']['tmp_name'],$dir.'/'.$file)) $imagePath='uploads/ads/'.$file;
   }
  }
  $q=$pdo->prepare('INSERT INTO advertisements(title,image_path,link_url,placement) VALUES(?,?,?,?)');
  $q->execute([mb_substr(trim($_POST['title']??''),0,180),$imagePath,mb_substr(trim($_POST['link_url']??''),0,255),in_array($_POST['placement']??'',['home','news','footer'],true)?$_POST['placement']:'home']);
  flash('success','Advertisement published.'); redirect('admin?page=shop');
 }
 if ($action==='ad-toggle') { require_can('settings');
  $q=$pdo->prepare('UPDATE advertisements SET is_active=1-is_active WHERE id=?'); $q->execute([(int)$_POST['ad_id']]);
  flash('success','Advertisement updated.'); redirect('admin?page=shop');
 }
 if ($action==='post-photo') { require_can('content');
  $pid=(int)($_POST['post_id']??0);
  if (empty($_FILES['photo']['tmp_name']) || ($_FILES['photo']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK) { flash('error','Photo choose gara.'); redirect('admin?page=news'); }
  if (($_FILES['photo']['size']??0) > 8*1024*1024) { flash('error','Photo must be under 8MB.'); redirect('admin?page=news'); }
  $mime=mime_content_type($_FILES['photo']['tmp_name']);
  $ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime] ?? null;
  if (!$ext) { flash('error','Photo must be JPG, PNG or WebP.'); redirect('admin?page=news'); }
  $dir=BASE_PATH.'/uploads/posts'; if (!is_dir($dir)) mkdir($dir,0755,true);
  $file='post-'.bin2hex(random_bytes(6)).'.'.$ext;
  if (!move_uploaded_file($_FILES['photo']['tmp_name'],$dir.'/'.$file)) { flash('error','Photo upload failed. uploads folder permission check gara.'); redirect('admin?page=news'); }
  $q=$pdo->prepare('UPDATE posts SET image_path=? WHERE id=?'); $q->execute(['uploads/posts/'.$file,$pid]);
  flash('success','Photo saved. Website ma dekhchha.'); redirect('admin?page=news');
 }
 if ($action==='ad-delete') { require_can('settings');
  $q=$pdo->prepare('DELETE FROM advertisements WHERE id=?'); $q->execute([(int)$_POST['ad_id']]);
  flash('success','Advertisement deleted.'); redirect('admin?page=shop');
 }
 if ($action==='sponsor-delete') { require_can('settings');
  $q=$pdo->prepare('DELETE FROM sponsors WHERE id=?'); $q->execute([(int)$_POST['sponsor_id']]);
  flash('success','Sponsor deleted.'); redirect('admin?page=shop');
 }
 if ($action==='merch-delete') { require_can('settings');
  $q=$pdo->prepare('DELETE FROM merchandise WHERE id=?'); $q->execute([(int)$_POST['merch_id']]);
  flash('success','Merchandise deleted.'); redirect('admin?page=shop');
 }
 if ($action==='post-edit') { require_can('content');
  $pid=(int)($_POST['post_id']??0);
  $title=mb_substr(trim($_POST['title']??''),0,220); $body=trim($_POST['body']??'');
  if($title===''||$body===''){ flash('error','Title ra body chahinchha.'); redirect('admin?page=news'); }
  $imagePath=null; $photoMsg='';
  if (!empty($_FILES['photo']['tmp_name']) && ($_FILES['photo']['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_OK) {
   $mime=mime_content_type($_FILES['photo']['tmp_name']);
   $ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif'][$mime] ?? null;
   if (!$ext || ($_FILES['photo']['size']??0)>8*1024*1024) $photoMsg=' Tara photo milena (JPG/PNG/WebP, 8MB muni).';
   else {
    $dir=BASE_PATH.'/uploads/posts'; if (!is_dir($dir)) mkdir($dir,0755,true);
    $file='post-'.bin2hex(random_bytes(6)).'.'.$ext;
    if (move_uploaded_file($_FILES['photo']['tmp_name'],$dir.'/'.$file)) $imagePath='uploads/posts/'.$file;
    else $photoMsg=' Tara photo upload fail bhayo.';
   }
  }
  if ($imagePath) { $q=$pdo->prepare('UPDATE posts SET title=?,body=?,image_path=? WHERE id=?'); $q->execute([$title,$body,$imagePath,$pid]); }
  else { $q=$pdo->prepare('UPDATE posts SET title=?,body=? WHERE id=?'); $q->execute([$title,$body,$pid]); }
  flash($photoMsg?'error':'success','News updated.'.$photoMsg); redirect('admin?page=news');
 }
 if ($action==='checkin') { require_can('moderation');
  $q=$pdo->prepare('UPDATE event_registrations SET checked_in_at=NOW() WHERE checkin_code=?'); $q->execute([trim($_POST['checkin_code']??'')]);
  flash($q->rowCount()?'success':'error',$q->rowCount()?'Checked in.':'Check-in code not found.'); redirect('admin?page=moderation');
 }
 redirect('admin');
}
if ($path==='admin-backup') {
 require_can('settings');
 header('Content-Type: application/sql'); header('Content-Disposition: attachment; filename="fanclub-backup-'.date('Ymd-His').'.sql"');
 $tables=$pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
 echo "-- Birgunj All Stars Fan Club backup ".date('c')."\nSET FOREIGN_KEY_CHECKS=0;\n";
 foreach($tables as $table){
  $create=$pdo->query("SHOW CREATE TABLE `{$table}`")->fetch();
  echo "\nDROP TABLE IF EXISTS `{$table}`;\n".array_values($create)[1].";\n";
  foreach($pdo->query("SELECT * FROM `{$table}`") as $row){
   $vals=array_map(fn($v)=>$v===null?'NULL':$pdo->quote((string)$v),array_values($row));
   echo "INSERT INTO `{$table}` VALUES(".implode(',',$vals).");\n";
  }
 }
 echo "SET FOREIGN_KEY_CHECKS=1;\n"; activity_log($pdo,'backup_download'); exit;
}
if ($path==='dashboard') require_login();
if ($path==='admin') require_admin();
$known=['home','about','news','events','matches','community','squad','directory','forum','leaderboard','standings','shop','register','login','forgot','reset-password','verify-otp','verify','dashboard','admin'];
$articleItem=null;
if (str_starts_with($path,'article/')) {
 $q=$pdo->prepare("SELECT * FROM posts WHERE slug=? AND status='published'"); $q->execute([substr($path,8)]); $articleItem=$q->fetch() ?: null;
 if (!$articleItem) http_response_code(404);
} elseif (!in_array($path,$known,true)) {
 http_response_code(404);
}
function rows(PDO $pdo,string $sql,array $params=[]):array { if($params){ $st=$pdo->prepare($sql); $st->execute($params); return $st->fetchAll(); } return $pdo->query($sql)->fetchAll(); }
$news=rows($pdo,"SELECT * FROM posts WHERE type='news' AND status='published' ORDER BY created_at DESC LIMIT 4");
$events=rows($pdo,"SELECT * FROM posts WHERE type='event' AND status='published' AND (event_date IS NULL OR event_date>=NOW()) ORDER BY event_date ASC,created_at DESC LIMIT 3");
$matches=rows($pdo,"SELECT * FROM matches ORDER BY COALESCE(kickoff_at,'9999-12-31') ASC LIMIT 5");
$polls=rows($pdo,"SELECT * FROM polls WHERE status='open' ORDER BY id DESC LIMIT 3");
$allMatches=rows($pdo,"SELECT * FROM matches ORDER BY COALESCE(kickoff_at,'9999-12-31') ASC LIMIT 50");
?><!doctype html><html lang="<?=e(lang())?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="description" content="<?=e(setting($pdo,'seo_description','Birgunj All Stars Fan Club — official fan community of Birgunj All Stars FC, Nepal Football League. News, squad, matches, membership card, gallery and fan discussion. One city, one passion, one family.'))?>">
<meta name="keywords" content="Birgunj fan club, Birgunj All Stars, Birgunj All Stars FC, BFC fan club, bfcfanclub, Nepal Football League, Birgunj football, Madhesh football, Ahmed Musa Birgunj">
<meta name="robots" content="index,follow,max-image-preview:large">
<meta name="author" content="Birgunj All Stars Fan Club">
<meta name="geo.region" content="NP-P2"><meta name="geo.placename" content="Birgunj, Madhesh, Nepal"><link rel="canonical" href="<?=e(((!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')?'https':'http').'://'.($_SERVER['HTTP_HOST']??'localhost').url($path==='home'?'':$path))?>"><script type="application/ld+json">{"@context":"https://schema.org","@type":"SportsOrganization","name":"Birgunj All Stars Fan Club","alternateName":"BFC Fan Club","sport":"Football","url":"https://bfcfanclub.com/","email":"birgunjallstarfanclub@gmail.com","address":{"@type":"PostalAddress","addressLocality":"Birgunj","addressRegion":"Madhesh","addressCountry":"NP"},"sameAs":["https://www.instagram.com/birgunjfc_fanclub","https://www.instagram.com/birgunjallstarsfc"]}</script><meta property="og:title" content="Birgunj All Stars Fan Club"><meta property="og:description" content="One city. One passion. One family."><meta property="og:type" content="website"><meta property="og:image" content="<?=e(((!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')?'https':'http').'://'.($_SERVER['HTTP_HOST']??'localhost').url('assets/logo.jpg'))?>"><meta property="og:image:alt" content="Birgunj All Stars Fan Club logo"><meta name="twitter:card" content="summary_large_image"><meta name="twitter:image" content="<?=e(((!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')?'https':'http').'://'.($_SERVER['HTTP_HOST']??'localhost').url('assets/logo.jpg'))?>"><link rel="icon" href="<?=e(url('assets/favicon.svg'))?>" type="image/svg+xml"><title><?=e(setting($pdo,'site_name','Birgunj All Stars Fan Club'))?></title><link rel="stylesheet" href="<?=e(url('assets/style.css?v=49'))?>"></head><body class="<?=$path==='admin'?'admin-page':''?>">
<header class="topbar"><a class="brand" href="<?=e(url('home'))?>"><span class="club-logo" role="img" aria-label="Birgunj All Stars logo"></span><span>BIRGUNJ <b>ALL STARS</b><small>FAN COMMUNITY</small></span></a><div class="lang-switch" aria-label="Language"><?php foreach(['en'=>'EN','ne'=>'नेपाली','bho'=>'भोजपुरी','mai'=>'मैथिली'] as $code=>$label): ?><a class="<?=lang()===$code?'on':''?>" href="?lang=<?=$code?>"><?=$label?></a><?php endforeach; ?></div><button class="menu-btn" type="button" aria-expanded="false" aria-controls="main-nav" aria-label="Menu"><span class="burger" aria-hidden="true"><i></i><i></i><i></i></span></button><nav id="main-nav"><a href="<?=e(url('home'))?>"><?=t('home')?></a><a href="<?=e(url('news'))?>"><?=t('news')?></a><a href="<?=e(url('matches'))?>"><?=t('matches')?></a><a href="<?=e(url('squad'))?>">Our squad</a><a href="<?=e(url('events'))?>"><?=t('events')?></a><a href="<?=e(url('forum'))?>">Discussion</a><a href="<?=e(url('gallery'))?>">Gallery</a><a href="<?=e(url('directory'))?>">Members</a><a class="nav-join" href="<?=e(url('register'))?>">Join the community</a></nav></header>
<?php if($msg=flash('success')): ?><div class="flash success"><?=e($msg)?></div><?php endif; ?><?php if($msg=flash('error')): ?><div class="flash"><?=e($msg)?></div><?php endif; ?>
<main>
<?php if($path==='home'): ?>
<section class="hero"><div class="hero-copy"><span class="eyebrow">BIRGUNJ • MADHESH • NEPAL</span><h1><?=t('hero_title')?></h1><p><?=t('hero_sub')?></p><div class="hero-buttons"><a class="btn primary" href="<?=e(url('login'))?>"><?=t('join')?> <span>↗</span></a><a class="btn ghost" href="<?=e(url('about'))?>"><?=t('about')?></a></div><div class="hero-note">Independent supporter community · Built with local pride</div></div><a class="hero-card" href="<?=e(url('login'))?>" aria-label="Get your membership card"><?=render_member_card(['name'=>'Your Name Here','verify_url'=>member_verify_url('SAMPLE','sample')])?><span class="hero-card-cta">Get your card &#8599;</span></a></section>
<section class="trust-strip"><span>LOCAL PRIDE</span><i></i><span>SPORTS COMMUNITY</span><i></i><span>MADHESH CULTURE</span><i></i><span>ONE FAMILY</span></section>
<section class="spotlight" id="spotlight"><span class="eyebrow">TEAM ROSTER</span><h2><span class="spot-player-word">PLAYER</span> <b>SPOTLIGHT</b></h2><div class="spot-stage"><div class="spot-track"><?php foreach(spotlight_players($pdo) as $pl): ?><article class="spot-slide<?=!empty($pl['photo_path'])?' has-photo':''?>"><?php if(!empty($pl['shirt_number'])): ?><span class="spot-number"><?=e($pl['shirt_number'])?></span><?php endif; ?><div class="spot-photo"><?php if(!empty($pl['photo_path'])): ?><img class="spot-ghost" src="<?=e(url($pl['photo_path']))?>" alt="" aria-hidden="true"><img class="spot-front" src="<?=e(url($pl['photo_path']))?>" alt="<?=e($pl['name'])?>"><?php else: ?>&#9917;<?php endif; ?></div><div class="spot-info"><h3 class="spot-name"><?=e($pl['name'])?></h3><p class="spot-meta"><?php if(!empty($pl['shirt_number'])): ?>#<?=e($pl['shirt_number'])?> &middot; <?php endif; ?><?=e($pl['position']?:'Birgunj All Stars')?></p><?php if(!empty($pl['country'])): ?><p class="spot-country"><?=e($pl['country'])?></p><?php endif; ?></div></article><?php endforeach; ?></div></div><div class="spot-controls"><button class="spot-btn spot-prev" type="button" aria-label="Previous player">&#8592;</button><span class="spot-count">01 / 01</span><button class="spot-btn spot-next" type="button" aria-label="Next player">&#8594;</button></div><a class="spot-cta" href="<?=e(url('squad'))?>">VIEW FULL SQUAD &#8594;</a></section>
<?php try{ $adsHome=rows($pdo,"SELECT * FROM advertisements WHERE is_active=1 AND placement='home' ORDER BY id DESC LIMIT 3"); }catch(Throwable $e){ $adsHome=[]; } if($path==='home'&&$adsHome): ?><section class="section ad-section"><?php foreach($adsHome as $ad): ?><a class="ad-banner" href="<?=e($ad['link_url']?:'#')?>" target="_blank" rel="noopener sponsored"><?php if(!empty($ad['image_path'])): ?><img src="<?=e(url($ad['image_path']))?>" alt="<?=e($ad['title'])?>" loading="lazy"><?php else: ?><span><?=e($ad['title'])?></span><?php endif; ?></a><?php endforeach; ?></section><?php endif; ?>
<section class="section"><div class="section-head"><div><span class="eyebrow">THE LATEST</span><h2><?=t('latest_news')?></h2></div><a class="text-link" href="<?=e(url('news'))?>">View all ↗</a></div><div class="cards"><?php foreach($news as $n): ?><article class="content-card"><?php if(!empty($n['image_path'])): ?><img class="post-card-img" src="<?=e(url($n['image_path']))?>" alt="" loading="lazy"><?php endif; ?><span class="tag">NEWS</span><h3><a class="card-link" href="<?=e(url('article/'.$n['slug']))?>"><?=e($n['title'])?></a></h3><p><?=e(excerpt(strip_tags($n['body'])))?></p><p><a class="btn primary small view-more" href="<?=e(url('article/'.$n['slug']))?>">View more ↗</a></p></article><?php endforeach; if(!$news): ?><p class="muted"><?=t('no_items')?></p><?php endif; ?></div></section>
<section class="section dark-section"><div class="section-head"><div><span class="eyebrow">ON THE FIELD</span><h2><?=t('upcoming_matches')?></h2></div><a class="text-link" href="<?=e(url('matches'))?>">Match centre ↗</a></div><div class="match-list"><?php foreach($matches as $m): ?><div class="match-row"><div><span class="tag"><?=e(strtoupper($m['status']))?></span><h3>Birgunj All Stars <em>vs</em> <?=e($m['opponent'])?></h3><p><?=e($m['competition']?:'Fixture')?> · <?=e($m['venue']?:'Venue TBA')?></p></div><strong><?= $m['kickoff_at']?e(date('d M Y, H:i',strtotime($m['kickoff_at']))):'Date TBA' ?></strong></div><?php endforeach; if(!$matches): ?><p class="muted">Fixtures will appear here when verified information is added.</p><?php endif; ?></div></section>
<?php elseif($path==='squad'): $squadPlayers=spotlight_players($pdo); ?><section class="page-hero"><span class="eyebrow">OUR SQUAD</span><h1>The All Stars squad</h1><p>International star power, Birgunj heart. Admin le player halne bittikai yaha aafai aauchha.</p></section><section class="spotlight" id="spotlight"><span class="eyebrow">TEAM ROSTER</span><h2><span class="spot-player-word">PLAYER</span> <b>SPOTLIGHT</b></h2><div class="spot-stage"><div class="spot-track"><?php foreach($squadPlayers as $pl): ?><article class="spot-slide<?=!empty($pl['photo_path'])?' has-photo':''?>"><?php if(!empty($pl['shirt_number'])): ?><span class="spot-number"><?=e($pl['shirt_number'])?></span><?php endif; ?><div class="spot-photo"><?php if(!empty($pl['photo_path'])): ?><img class="spot-ghost" src="<?=e(url($pl['photo_path']))?>" alt="" aria-hidden="true"><img class="spot-front" src="<?=e(url($pl['photo_path']))?>" alt="<?=e($pl['name'])?>"><?php else: ?>&#9917;<?php endif; ?></div><div class="spot-info"><h3 class="spot-name"><?=e($pl['name'])?></h3><p class="spot-meta"><?php if(!empty($pl['shirt_number'])): ?>#<?=e($pl['shirt_number'])?> &middot; <?php endif; ?><?=e($pl['position']?:'Birgunj All Stars')?></p><?php if(!empty($pl['country'])): ?><p class="spot-country"><?=e($pl['country'])?></p><?php endif; ?></div></article><?php endforeach; ?></div></div><div class="spot-controls"><button class="spot-btn spot-prev" type="button" aria-label="Previous player">&#8592;</button><span class="spot-count">01 / 01</span><button class="spot-btn spot-next" type="button" aria-label="Next player">&#8594;</button></div></section><section class="section"><div class="squad-grid">
<?php foreach($squadPlayers as $sp): ?><article class="player-card"><span class="pc-stripes" aria-hidden="true"></span><div class="pc-top"><span class="pc-logo"></span><span class="pc-club">BIRGUNJ<br>ALL STARS</span><?php if(!empty($sp['country']) && stripos($sp['name'],'coming soon')===false): ?><span class="pc-flag"><?=e($sp['country'])?></span><?php endif; ?></div>
<?php if(!empty($sp['photo_path'])): ?><img class="pc-photo" src="<?=e(url($sp['photo_path']))?>" alt="<?=e($sp['name'])?>" loading="lazy"><?php else: ?><div class="pc-silhouette" aria-hidden="true"><span class="pc-head"></span><span class="pc-body"></span><span class="pc-ball">⚽</span></div><?php endif; ?>
<div class="pc-info"><span class="pc-role"><?=e($sp['position']?:'Player')?></span><h3><?=e($sp['name'])?></h3><?php if(!empty($sp['shirt_number'])): ?><p class="pc-number">#<?=e($sp['shirt_number'])?></p><?php endif; ?></div></article><?php endforeach; ?>
</div></section>
<?php elseif($path==='about'): ?><section class="page-hero"><span class="eyebrow">WHO WE ARE</span><h1>A fan community rooted in Birgunj.</h1><p>A place for supporters to connect through sport, friendship and Madhesh's rich cultural identity.</p></section><section class="section prose"><h2>Our purpose</h2><p>Bring supporters together, celebrate the city, encourage positive participation and create a welcoming community for fans at home and abroad.</p><div class="notice">This website is an independent supporter-community platform. Do not present it as an official club channel unless written authorization has been obtained.</div><h2>Our values</h2><p>Respect · Inclusion · Local culture · Fair play · Community service</p></section>
<?php elseif($path==='news' || $path==='events'): $type=$path==='events'?'event':'news'; $items=$pdo->prepare("SELECT * FROM posts WHERE type=? AND status='published' ORDER BY created_at DESC");$items->execute([$type]); ?><section class="page-hero"><span class="eyebrow">COMMUNITY JOURNAL</span><h1><?=e(ucfirst($type))?></h1><p>Stories and updates from the supporter community.</p></section><section class="section"><div class="cards"><?php foreach($items as $item): ?><article class="content-card"><?php if(!empty($item['image_path'])): ?><img class="post-card-img" src="<?=e(url($item['image_path']))?>" alt="" loading="lazy"><?php endif; ?><span class="tag"><?=e(strtoupper($type))?></span><h3><a class="card-link" href="<?=e(url('article/'.$item['slug']))?>"><?=e($item['title'])?></a></h3><p><?=e(excerpt(strip_tags($item['body']),220))?></p><small><?=e(date('d M Y',strtotime($item['created_at'])))?></small><p><a class="btn primary small view-more" href="<?=e(url('article/'.$item['slug']))?>">View more ↗</a></p></article><?php endforeach; ?></div></section>
<?php elseif(str_starts_with($path,'article/')): $item=$articleItem; ?><section class="section prose"><?php if($item): ?><span class="eyebrow"><?=e(strtoupper($item['type']))?></span><h1><?=e($item['title'])?></h1><p class="muted"><?=e(date('d M Y',strtotime($item['created_at'])))?></p><?php if(!empty($item['image_path'])): ?><p><img class="post-hero-img" src="<?=e(url($item['image_path']))?>" alt="" loading="lazy"></p><?php endif; ?><div><?=nl2br(e($item['body']))?></div>
<?php if($item['type']==='event'&&user()): ?><form method="post" action="<?=e(url('event-register'))?>"><?=csrf_field()?><input type="hidden" name="post_id" value="<?=$item['id']?>"><button class="btn primary small">Register for this event</button></form><?php endif; ?>
<h2 style="margin-top:36px">Comments</h2>
<?php $st=$pdo->prepare("SELECT c.*,u.name FROM comments c JOIN users u ON u.id=c.user_id WHERE c.post_id=? AND c.status='visible' ORDER BY c.id ASC"); $st->execute([$item['id']]); foreach($st->fetchAll() as $c): ?><div class="panel"><b><?=e($c['name'])?></b><p><?=nl2br(e($c['body']))?></p></div><?php endforeach; ?>
<?php if(user()): ?><form method="post" action="<?=e(url('comment'))?>"><?=csrf_field()?><input type="hidden" name="post_id" value="<?=$item['id']?>"><label>Your comment<textarea name="body" rows="3" required></textarea></label><button class="btn primary small">Post comment</button></form><?php else: ?><p><a href="<?=e(url('login'))?>">Sign in</a> to comment.</p><?php endif; ?>
<?php else: ?><h1>Article not found</h1><?php endif; ?></section>
<?php elseif($path==='matches'): ?><section class="page-hero"><span class="eyebrow">MATCH CENTRE</span><h1>Fixtures & predictions</h1><p>Only publish match details after verification by an authorized content manager.</p></section><section class="section"><div class="match-list"><?php foreach($allMatches as $m): ?><div class="match-row"><div><span class="tag"><?=e(strtoupper($m['status']))?></span><h3>Birgunj All Stars <em>vs</em> <?=e($m['opponent'])?></h3><p><?=e($m['competition']?:'')?></p><small><?=e($m['venue']?:'Venue TBA')?> · <?=e($m['kickoff_at']?:'Date TBA')?></small></div><?php if($m['status']==='completed'): ?><strong><?=e((string)$m['home_score'])?> - <?=e((string)$m['away_score'])?></strong><?php elseif(user()): ?><form method="post" action="<?=e(url('prediction'))?>"><?=csrf_field()?><input type="hidden" name="match_id" value="<?=$m['id']?>"><div class="score-input"><input type="number" min="0" max="20" name="home_score" placeholder="Home" required><b>:</b><input type="number" min="0" max="20" name="away_score" placeholder="Away" required></div><button class="btn small primary">Predict</button></form><?php else: ?><a href="<?=e(url('login'))?>">Login to predict</a><?php endif; ?></div><?php endforeach; if(!$allMatches): ?><p class="muted">No verified fixtures published.</p><?php endif; ?></div></section>
<?php elseif($path==='community'): ?><section class="page-hero"><span class="eyebrow">FAN ZONE</span><h1>Have your say.</h1><p>Participate in community polls. One account, one vote per poll.</p></section><section class="section"><div class="cards">
<?php foreach($polls as $poll):
  $voted=false; $counts=['a'=>0,'b'=>0];
  try{ $st=$pdo->prepare("SELECT choice,COUNT(*) c FROM poll_votes WHERE poll_id=? GROUP BY choice"); $st->execute([$poll['id']]);
       foreach($st->fetchAll() as $r){ if(isset($counts[$r['choice']])) $counts[$r['choice']]=(int)$r['c']; }
       if(user()){ $st=$pdo->prepare("SELECT COUNT(*) FROM poll_votes WHERE poll_id=? AND user_id=?"); $st->execute([$poll['id'],user()['id']]); $voted=(int)$st->fetchColumn()>0; }
  }catch(Throwable $e){}
  $total=max(1,$counts['a']+$counts['b']); ?>
<article class="content-card"><span class="tag">COMMUNITY POLL</span><h3><?=e($poll['question'])?></h3>
<?php if($voted): ?>
<p class="poll-done">✓ Vote bhayo, dhanyabad!</p>
<div class="bar-row"><span><?=e($poll['option_a'])?></span><div class="bar"><i style="width:<?=round($counts['a']/$total*100)?>%"></i></div><b><?=round($counts['a']/$total*100)?>%</b></div>
<div class="bar-row"><span><?=e($poll['option_b'])?></span><div class="bar"><i style="width:<?=round($counts['b']/$total*100)?>%"></i></div><b><?=round($counts['b']/$total*100)?>%</b></div>
<p class="muted"><?=$counts['a']+$counts['b']?> votes</p>
<?php elseif(user()): ?><form method="post" action="<?=e(url('poll-vote'))?>"><?=csrf_field()?><input type="hidden" name="poll_id" value="<?=$poll['id']?>">
<label class="choice"><input type="radio" name="choice" value="a" required> <?=e($poll['option_a'])?></label>
<label class="choice"><input type="radio" name="choice" value="b"> <?=e($poll['option_b'])?></label>
<button class="btn primary small">Vote</button></form>
<?php else: ?><p><a href="<?=e(url('login'))?>">Sign in</a> to vote.</p><?php endif; ?>
</article><?php endforeach; if(!$polls): ?><p class="muted">No open polls right now.</p><?php endif; ?></div></section>
<?php elseif($path==='register'): ?><section class="auth-wrap"><form class="auth-card" method="post"><?=csrf_field()?><span class="eyebrow">JOIN THE COMMUNITY</span><h1>Create your account</h1><label><?=t('name')?><input name="name" required maxlength="120"></label><label><?=t('email')?><input type="email" name="email" required></label><label><?=t('phone')?><input name="phone"></label><label><?=t('password')?><input type="password" name="password" minlength="10" required></label><button class="btn primary">Create account</button><p>Already registered? <a href="<?=e(url('login'))?>">Sign in</a></p></form></section>
<?php elseif($path==='login'): ?><section class="auth-wrap"><form class="auth-card" method="post"><?=csrf_field()?><span class="eyebrow">MEMBER ACCESS</span><h1>Welcome back.</h1><label><?=t('email')?><input type="email" name="email" required></label><label><?=t('password')?><input type="password" name="password" required></label><button class="btn primary">Sign in</button><p><a href="<?=e(url('forgot'))?>">Forgot password?</a></p><p>New here? <a href="<?=e(url('register'))?>">Create an account</a></p></form></section>
<?php elseif($path==='verify-otp'): $otpEmail=$_SESSION['_pending_admin']['email']??($_SESSION['_pending_register']['email']??''); ?><section class="auth-wrap"><form class="auth-card" method="post"><?=csrf_field()?><span class="eyebrow">EMAIL VERIFICATION</span><h1>Enter verification code</h1><p class="muted">6-digit code <?=e($otpEmail)?> ma pathako xa. Code 10 minute samma matra chalchha.</p><label>Verification code<input class="otp-input" name="otp" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required></label><button class="btn primary">Verify</button></form><form method="post" action="<?=e(url('resend-otp'))?>" style="text-align:center;margin-top:14px"><?=csrf_field()?><button class="btn ghost small">Resend code</button></form></section>
<?php elseif($path==='verify'): ensure_card_columns($pdo); $code=trim($_GET['code']??''); $token=trim($_GET['t']??''); $member=null;
if($code==='SAMPLE'){ $member=['name'=>'Sample Member','member_code'=>'BAAS-SAMPLE','membership_type'=>'Premium Member','valid_till'=>date('Y-m-d',strtotime('+1 year')),'city'=>'Birgunj, Nepal','photo_path'=>null]; }
elseif($code!==''&&$token!==''){ $q=$pdo->prepare("SELECT a.*,u.name FROM membership_applications a JOIN users u ON u.id=a.user_id WHERE a.member_code=? AND a.status='approved'"); $q->execute([$code]); $row=$q->fetch(); if($row&&!empty($row['verify_token'])&&hash_equals($row['verify_token'],$token)&&($row['card_status']??'active')==='active'&&(!$row['valid_till']||strtotime($row['valid_till'])>=strtotime('today'))) $member=$row; } ?>
<section class="section"><div class="verify-card"><span class="club-logo" style="width:84px;height:84px" role="img" aria-label="Birgunj All Stars Fan Club logo"></span>
<?php if($member): ?><p class="verify-ok">&#10003; GENUINE MEMBER</p>
<?php if(!empty($member['photo_path'])): ?><p><img src="<?=e(url($member['photo_path']))?>" alt=""></p><?php endif; ?>
<h1><?=e($member['name'])?></h1>
<p><b>Member ID:</b> <?=e($member['member_code'])?><br><b>Membership:</b> <?=e('One Year Member')?><br><b>Valid till:</b> <?=e($member['valid_till']?date('d M Y',strtotime($member['valid_till'])):'')?><br><b>City:</b> <?=e($member['city']?:'Birgunj, Nepal')?></p>
<p class="muted">Yo card Birgunj All Stars Fan Club ko official website bata verify bhayo.</p>
<?php else: ?><p class="verify-bad">&#10007; CARD NOT VERIFIED</p><h1>Yo card genuine hoina</h1><p class="muted">Yo QR hamro website ko kunai approved member sanga mildaina. Card fake huna sakchha.</p><?php endif; ?>
<p><a class="btn primary small" href="<?=e(url('home'))?>">Fan club homepage</a></p></div></section>
<?php elseif($path==='directory'): $qstr=trim($_GET['q']??'');
$sql="SELECT a.*,u.name FROM membership_applications a JOIN users u ON u.id=a.user_id WHERE a.status='approved'";
$params=[]; if($qstr!==''){ $sql.=" AND (u.name LIKE ? OR a.member_code LIKE ? OR a.city LIKE ?)"; $params=['%'.$qstr.'%','%'.$qstr.'%','%'.$qstr.'%']; }
$sql.=" ORDER BY u.name ASC LIMIT 100"; $st=$pdo->prepare($sql); $st->execute($params); $dirMembers=$st->fetchAll(); ?>
<section class="page-hero"><span class="eyebrow">MEMBER DIRECTORY</span><h1>Our members</h1><p>Approved Birgunj All Stars Fan Club members.</p></section>
<section class="section"><form method="get" class="search-row"><input name="q" value="<?=e($qstr)?>" placeholder="Search name, member ID or city"><button class="btn primary small">Search</button></form>
<div class="member-cards"><?php foreach($dirMembers as $m): ?><?=render_member_card(['name'=>$m['name'],'code'=>$m['member_code']??'','type'=>'One Year Member','valid'=>$m['valid_till']?date('d M Y',strtotime($m['valid_till'])):'','city'=>$m['city']?:'Birgunj, Nepal','photo_url'=>!empty($m['photo_path'])?url($m['photo_path']):'','verify_url'=>!empty($m['verify_token'])?member_verify_url($m['member_code'],$m['verify_token']):''])?><?php endforeach; ?></div>
<div class="make-card-cta"><h2>तपाईंको पनि यस्तै मेम्बरशिप कार्ड बनाउने?</h2><p>समुदायमा जोडिनुहोस्, फोटो हाल्नुहोस्, एडमिन स्वीकृतिपछि प्रिमियम कार्ड इमेलमा आउँछ।</p><a class="btn primary" href="<?=e(url('register'))?>">Make my membership card ↗</a></div>
<?php if(!$dirMembers): ?><p class="muted">No members found.</p><?php endif; ?></section>

<?php elseif($path==='forum'): $topicId=(int)($_GET['topic']??0); ?>
<section class="forum-hero"><span class="eyebrow">DISCUSSION</span><h1>Fan <b>discussion</b></h1><p>Match talk, chants, travel plans — sabai yaha. Timro awaz, hamro club.</p><div class="forum-chips"><span>⚽ Match talk</span><span>📣 Chants</span><span>🚌 Away travel</span><span>🏆 Predictions</span></div></section>
<section class="section">
<?php if($topicId): $st=$pdo->prepare("SELECT t.*,COALESCE(NULLIF(t.display_name,''),u.name) AS name FROM forum_topics t JOIN users u ON u.id=t.user_id WHERE t.id=? AND t.status<>'hidden'"); $st->execute([$topicId]); $topic=$st->fetch(); ?>
<?php if($topic): ?><div class="panel"><h2><?=e($topic['title'])?></h2><p class="author-line"><span class="topic-avatar"><?=e(mb_strtoupper(mb_substr($topic['name'],0,1)))?></span><b><?=e($topic['name'])?></b><small><?=e(date('d M Y',strtotime($topic['created_at'])))?></small></p><p><?=nl2br(e($topic['body']))?></p></div>
<?php $st=$pdo->prepare("SELECT r.*,COALESCE(NULLIF(r.display_name,''),u.name) AS name FROM forum_replies r JOIN users u ON u.id=r.user_id WHERE r.topic_id=? AND r.status='visible' ORDER BY r.id ASC"); $st->execute([$topicId]); foreach($st->fetchAll() as $r): ?>
<div class="panel reply-card"><p class="author-line"><span class="topic-avatar"><?=e(mb_strtoupper(mb_substr($r['name'],0,1)))?></span><b><?=e($r['name'])?></b><small><?=e(date('d M Y',strtotime($r['created_at'])))?></small></p><p><?=nl2br(e($r['body']))?></p></div><?php endforeach; ?>
<?php if(user()): ?><div class="panel reply-box"><h3>Reply</h3><p class="author-line"><span class="topic-avatar"><?=e(mb_strtoupper(mb_substr(user()['name'],0,1)))?></span><b><?=e(user()['name'])?></b></p><form method="post" action="<?=e(url('forum-reply'))?>"><?=csrf_field()?><input type="hidden" name="topic_id" value="<?=$topicId?>"><label>Timro naam<input name="display_name" placeholder="Brishab" maxlength="80"></label><label>Message<textarea name="body" rows="4" required></textarea></label><button class="btn primary small">Post reply</button></form></div>
<?php else: ?><p><a href="<?=e(url('login'))?>">Sign in</a> to reply.</p><?php endif; ?>
<?php else: ?><p class="muted">Discussion not found.</p><?php endif; ?>
<p><a href="<?=e(url('forum'))?>">&larr; All discussions</a></p>
<?php else: $topics=rows($pdo,"SELECT t.*,COALESCE(NULLIF(t.display_name,''),u.name) AS name,(SELECT COUNT(*) FROM forum_replies r WHERE r.topic_id=t.id AND r.status='visible') replies FROM forum_topics t JOIN users u ON u.id=t.user_id WHERE t.status<>'hidden' ORDER BY t.is_pinned DESC,t.id DESC LIMIT 50"); ?>
<?php if(user()): ?><div class="panel forum-start"><h2>💬 Start a discussion</h2><form method="post" action="<?=e(url('forum-new'))?>"><?=csrf_field()?><label>Timro naam<input name="display_name" placeholder="Brishab" maxlength="80"></label><label>Title<input name="title" required maxlength="220"></label><label>Message<textarea name="body" rows="4" required></textarea></label><button class="btn primary small">Post discussion</button></form></div>
<?php else: ?><p><a href="<?=e(url('login'))?>">Sign in</a> to start a discussion.</p><?php endif; ?>
<?php foreach($topics as $t): ?><a class="topic-card" href="<?=e(url('forum?topic='.$t['id']))?>"><span class="topic-avatar"><?=e(mb_strtoupper(mb_substr($t['name'],0,1)))?></span><span class="topic-main"><b><?=e($t['title'])?></b><small>By <?=e($t['name'])?> · <?=e(date('d M Y',strtotime($t['created_at'])))?></small></span><span class="topic-replies">💬 <?=$t['replies']?></span></a><?php endforeach; ?>
<?php if(!$topics): ?><p class="muted">No discussions yet. Pahilo discussion timi suru gara!</p><?php endif; ?>
<?php endif; ?></section>

<?php elseif($path==='gallery'): try{ $galleryItems=rows($pdo,"SELECT * FROM gallery_items ORDER BY id DESC LIMIT 100"); }catch(Throwable $e){ $galleryItems=[]; } ?>
<section class="forum-hero"><span class="eyebrow">GALLERY</span><h1>Official <b>gallery</b></h1><p>Game photo, fan moment ra official video haru yaha.</p></section>
<section class="section"><div class="gallery-grid"><?php foreach($galleryItems as $g): ?><figure class="gallery-item"><?php if($g['media_type']==='video'): ?><video src="<?=e(url($g['file_path']))?>" controls preload="metadata"></video><?php else: ?><img src="<?=e(url($g['file_path']))?>" alt="<?=e($g['title']?:'Birgunj All Stars Fan Club photo')?>" loading="lazy"><?php endif; ?><?php if($g['title']): ?><figcaption><?=e($g['title'])?></figcaption><?php endif; ?></figure><?php endforeach; ?></div>
<?php if(!$galleryItems): ?><p class="muted" style="text-align:center">Gallery photo chadai aauchha. Admin le halne bittikai yaha dekhchha.</p><?php endif; ?></section>

<?php elseif($path==='leaderboard'): $fans=rows($pdo,"SELECT name,points FROM users WHERE role='member' ORDER BY points DESC,id ASC LIMIT 50"); $fom=setting($pdo,'fan_of_month',''); ?>
<section class="page-hero"><span class="eyebrow">FAN LEADERBOARD</span><h1>Top fans</h1><p>Forum, comments ra predictions bata points kamaune.</p></section>
<section class="section"><?php if($fom): ?><div class="panel"><h2>Fan of the Month</h2><p><b><?=e($fom)?></b></p></div><?php endif; ?>
<div class="panel"><div class="table-scroll"><table><tr><th>#</th><th>Fan</th><th>Points</th></tr>
<?php foreach($fans as $i=>$f): ?><tr><td><?=$i+1?></td><td><?=e($f['name'])?></td><td><b><?=(int)$f['points']?></b></td></tr><?php endforeach; ?>
</table></div><?php if(!$fans): ?><p class="muted">No fan points yet.</p><?php endif; ?></div></section>

<?php elseif($path==='standings'): $table=rows($pdo,"SELECT * FROM standings ORDER BY points DESC,(goals_for-goals_against) DESC,goals_for DESC"); ?>
<section class="page-hero"><span class="eyebrow">COMPETITION</span><h1>Standings</h1><p>League table, admin bata update huncha.</p></section>
<section class="section"><div class="panel"><div class="table-scroll"><table><tr><th>#</th><th>Team</th><th>P</th><th>W</th><th>D</th><th>L</th><th>GF</th><th>GA</th><th>Pts</th></tr>
<?php foreach($table as $i=>$s): ?><tr><td><?=$i+1?></td><td><b><?=e($s['team'])?></b></td><td><?=$s['played']?></td><td><?=$s['won']?></td><td><?=$s['drawn']?></td><td><?=$s['lost']?></td><td><?=$s['goals_for']?></td><td><?=$s['goals_against']?></td><td><b><?=$s['points']?></b></td></tr><?php endforeach; ?>
</table></div><?php if(!$table): ?><p class="muted">Standings not published yet.</p><?php endif; ?></div></section>

<?php elseif($path==='shop'): $merch=rows($pdo,"SELECT * FROM merchandise WHERE is_active=1 ORDER BY id DESC"); $sponsors=rows($pdo,"SELECT * FROM sponsors WHERE is_active=1 ORDER BY id DESC"); ?>
<section class="page-hero"><span class="eyebrow">FAN SHOP &amp; SPONSORS</span><h1>Merchandise</h1><p>Fan club merchandise catalogue.</p></section>
<section class="section"><div class="cards"><?php foreach($merch as $m): ?><article class="content-card"><h3><?=e($m['name'])?></h3><p><b>NPR <?=e(number_format((float)$m['price'],0))?></b></p><p><?=e($m['description']??'')?></p></article><?php endforeach; ?></div>
<?php if(!$merch): ?><p class="muted">Merchandise coming soon.</p><?php endif; ?>
<?php if($sponsors): ?><h2 style="margin-top:36px">Our sponsors</h2><div class="cards"><?php foreach($sponsors as $s): ?><article class="content-card"><h3><?=e($s['name'])?></h3><p><?=e($s['tier']??'')?></p><?php if($s['website']): ?><a href="<?=e($s['website'])?>" target="_blank" rel="noopener">Visit</a><?php endif; ?></article><?php endforeach; ?></div><?php endif; ?></section>

<?php elseif($path==='forgot'): ?><section class="auth-wrap"><form class="auth-card" method="post"><?=csrf_field()?><span class="eyebrow">PASSWORD RECOVERY</span><h1>Forgot password?</h1><label>Email<input type="email" name="email" required></label><button class="btn primary">Send reset code</button><p><a href="<?=e(url('login'))?>">Back to sign in</a></p></form></section>
<?php elseif($path==='reset-password'): ?><section class="auth-wrap"><form class="auth-card" method="post"><?=csrf_field()?><span class="eyebrow">PASSWORD RECOVERY</span><h1>Set new password</h1><label>Verification code<input class="otp-input" name="otp" inputmode="numeric" maxlength="6" required></label><label>New password<input type="password" name="password" minlength="10" required></label><button class="btn primary">Change password</button></form></section>
<?php elseif($path==='dashboard'): require_login(); ensure_card_columns($pdo); $q=$pdo->prepare('SELECT * FROM membership_applications WHERE user_id=? ORDER BY id DESC');$q->execute([user()['id']]);$apps=$q->fetchAll(); $approved=null; foreach($apps as $a){ if($a['status']==='approved'){ $approved=$a; break; } } ?><section class="page-hero"><span class="eyebrow">MEMBER SPACE</span><h1><?=t('welcome')?>, <?=e(user()['name'])?></h1><p>Your supporter account, premium member card and membership applications.</p></section><section class="section"><?php if($approved): ?><div class="dashboard-card"><?=render_member_card(['name'=>user()['name'],'code'=>$approved['member_code']??'','type'=>$approved['membership_type']??'Premium Member','valid'=>!empty($approved['valid_till'])?date('d M Y',strtotime($approved['valid_till'])):'','city'=>$approved['city']??'Birgunj, Nepal','photo_url'=>!empty($approved['photo_path'])?url($approved['photo_path']):null,'verify_url'=>(!empty($approved['member_code'])&&!empty($approved['verify_token']))?member_verify_url($approved['member_code'],$approved['verify_token']):null])?><div class="card-actions"><a class="btn primary small" href="<?=e(url('card-download'))?>">Download card (PNG)</a></div><p class="muted card-hint"><?php if(!empty($approved['card_emailed_at'])): ?>Card photo emailed to <?=e($approved['contact_email']?:user()['email'])?> on <?=e(date('d M Y',strtotime($approved['card_emailed_at'])))?>.<?php else: ?>Approved! Download your card above.<?php endif; ?></p></div><?php endif; ?><div class="dashboard-grid"><div class="panel"><h2>Account</h2><p><?=e(user()['email'])?></p><p>Role: <?=e(user()['role'])?></p><a class="btn ghost" href="<?=e(url('logout'))?>">Sign out</a>
<h3 style="margin-top:22px">Edit profile</h3><form method="post" action="<?=e(url('profile-edit'))?>"><?=csrf_field()?><label>Name<input name="name" value="<?=e(user()['name'])?>" required></label><label>Phone<input name="phone" value="<?=e(user()['phone']??'')?>"></label><label>Bio<textarea name="bio" rows="3"><?=e(user()['bio']??'')?></textarea></label><button class="btn primary small">Save profile</button></form>
<?php if($approved): ?><form method="post" action="<?=e(url('renew'))?>" style="margin-top:14px"><?=csrf_field()?><button class="btn ghost small">Renew membership (+1 year)</button></form><?php endif; ?>
<h3 style="margin-top:22px">Notifications</h3>
<?php $st=$pdo->prepare('SELECT * FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 10'); $st->execute([user()['id']]); $notifs=$st->fetchAll(); foreach($notifs as $n): ?><p><b><?=e($n['title'])?></b><br><?=e($n['body']??'')?></p><?php endforeach; if(!$notifs): ?><p class="muted">No notifications.</p><?php endif; ?>
</div><div class="panel"><h2><?=t('apply_membership')?></h2><p class="muted">Admin approve garepachi premium card ko photo tapai ko email ma aauchha.</p><form method="post" enctype="multipart/form-data" action="<?=e(url('membership'))?>"><?=csrf_field()?><label>Email (card yahi mail ma aauchha)<input type="email" name="contact_email" value="<?=e(user()['email'])?>" required></label><label>City / country<input name="city" placeholder="Birgunj, Nepal"></label><label>Membership type<select name="membership_type"><option>One Year Member</option></select></label><label>Your photo (card ko lagi)<input type="file" name="photo" accept="image/*"></label><label>Why would you like to join?<textarea name="reason" rows="4"></textarea></label><button class="btn primary">Submit application</button></form><h3>Application history</h3><?php foreach($apps as $a): ?><p>Application #<?=$a['id']?> — <b><?=e($a['status'])?></b><?php if(!empty($a['member_code'])): ?> · <?=e($a['member_code'])?><?php endif; ?></p><?php endforeach; if(!$apps): ?><p class="muted">No application yet.</p><?php endif; ?></div></div></section>
<?php elseif($path==='admin'): require_admin(); ensure_card_columns($pdo); ensure_players_table($pdo);
$page=$_GET['page']??'overview'; if(!in_array($page,['overview','memberships','players','news','events','matches','polls','football','moderation','shop','accounts','logs','settings'],true)) $page='overview';
$pendingCount=(int)$pdo->query("SELECT COUNT(*) FROM membership_applications WHERE status='pending'")->fetchColumn();
$approvedCount=(int)$pdo->query("SELECT COUNT(*) FROM membership_applications WHERE status='approved'")->fetchColumn();
$memberCount=(int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$playerCount=(int)$pdo->query("SELECT COUNT(*) FROM players WHERE is_active=1")->fetchColumn();
$nav=['overview'=>'Overview','memberships'=>'Membership approval'.($pendingCount?' ('.$pendingCount.')':''),'players'=>'Squad players','news'=>'News','events'=>'Events','matches'=>'Matches','polls'=>'Polls','football'=>'Football data','gallery'=>'Gallery','moderation'=>'Moderation','shop'=>'Shop & sponsors','accounts'=>'Accounts','logs'=>'Activity logs','settings'=>'Settings & SEO'];
?>
<section class="page-hero admin-hero"><button class="admin-dots" type="button" aria-label="Admin menu" aria-expanded="false"><i></i><i></i><i></i></button><span class="eyebrow">CONTROL ROOM</span><h1>Admin panel</h1><p>Birgunj All Stars Fan Club — sabai control yaha bata.</p></section>
<section class="section admin-layout">
<nav class="admin-nav"><div class="admin-side-head"><span class="club-logo" style="width:54px;height:54px"></span><b>ADMIN<br>PANEL</b></div><?php $navIcons=['overview'=>'▦','memberships'=>'✓','players'=>'⚽','news'=>'📰','events'=>'📅','matches'=>'🏟','polls'=>'📊','football'=>'🏆','moderation'=>'🛡','shop'=>'🛍','accounts'=>'👥','logs'=>'🧾','settings'=>'⚙']; foreach($nav as $k=>$label): ?><a class="<?=$page===$k?'on':''?>" href="<?=e(url('admin?page='.$k))?>"><span class="admin-nav-icon"><?=$navIcons[$k]??'•'?></span><?=e($label)?></a><?php endforeach; ?><div class="admin-side-foot"><a href="<?=e(url('home'))?>">🌐 View website</a><a href="<?=e(url('logout'))?>">⏻ Logout</a></div></nav>

<?php if($page==='overview'): ?>
<div class="stat-grid">
 <div class="stat-card"><b><?=$pendingCount?></b><span>Pending memberships</span></div>
 <div class="stat-card"><b><?=$approvedCount?></b><span>Approved members</span></div>
 <div class="stat-card"><b><?=$memberCount?></b><span>Total accounts</span></div>
 <div class="stat-card"><b><?=$playerCount?></b><span>Players showing</span></div>
</div>
<?php $byType=rows($pdo,"SELECT membership_type,COUNT(*) c FROM membership_applications WHERE status='approved' GROUP BY membership_type"); $maxType=max(1,...array_map(fn($r)=>(int)$r['c'],$byType?:[['c'=>1]])); ?>
<div class="panel"><h2>Approved members by type</h2><?php foreach($byType as $r): ?><div class="bar-row"><span><?=e($r['membership_type'])?></span><div class="bar"><i style="width:<?=round($r['c']/$maxType*100)?>%"></i></div><b><?=$r['c']?></b></div><?php endforeach; ?><?php if(!$byType): ?><p class="muted">No approved members yet.</p><?php endif; ?></div>


<?php elseif($page==='memberships'):
$applications=rows($pdo,"SELECT a.*,u.name,u.email FROM membership_applications a JOIN users u ON u.id=a.user_id WHERE a.status='pending' ORDER BY a.id DESC");
$approvedApps=rows($pdo,"SELECT a.*,u.name,u.email FROM membership_applications a JOIN users u ON u.id=a.user_id WHERE a.status='approved' ORDER BY a.id DESC LIMIT 50"); ?>
<div class="panel"><h2>Pending membership applications</h2><div class="member-grid">
<?php foreach($applications as $a): ?><div class="application"><b><?=e($a['name'])?></b><small><?=e($a['contact_email']?:$a['email'])?> · <?=e($a['city'])?> · <?=e('One Year Member')?></small>
<?php if(!empty($a['photo_path'])): ?><p><img src="<?=e(url($a['photo_path']))?>" alt="" style="width:72px;height:84px;object-fit:cover;border-radius:10px;border:2px solid #ff5a00"></p><?php endif; ?>
<p><?=e($a['reason'])?></p>
<form method="post" action="<?=e(url('admin-membership'))?>"><?=csrf_field()?><input type="hidden" name="application_id" value="<?=$a['id']?>"><button class="btn small primary" name="decision" value="approved">Approve &amp; email card</button> <button class="btn small danger" name="decision" value="rejected">Reject</button></form></div><?php endforeach; ?>
<?php if(!$applications): ?><p class="muted">No pending applications.</p><?php endif; ?></div></div>
<div class="panel"><h2>Approved members</h2><div class="member-grid">
<?php foreach($approvedApps as $a): ?><div class="application"><b><?=e($a['name'])?></b><small><?=e($a['member_code']??'')?> · <?=e($a['contact_email']?:$a['email'])?><?php if(!empty($a['card_emailed_at'])): ?> · card emailed <?=e(date('d M Y',strtotime($a['card_emailed_at'])))?><?php else: ?> · card email not sent yet<?php endif; ?></small>
<form method="post" action="<?=e(url('admin-resend-card'))?>"><?=csrf_field()?><input type="hidden" name="application_id" value="<?=$a['id']?>"><button class="btn small ghost">Resend card email</button></form>
<form method="post" action="<?=e(url('admin-v2'))?>" style="display:inline-flex;gap:6px;margin-top:8px"><?=csrf_field()?><input type="hidden" name="action" value="card-status"><input type="hidden" name="application_id" value="<?=$a['id']?>"><select name="card_status"><?php foreach(['active','expired','suspended','revoked'] as $cs): ?><option <?=(($a['card_status']??'active')===$cs)?'selected':''?>><?=$cs?></option><?php endforeach; ?></select><button class="btn small ghost">Card status</button></form>

</div><?php endforeach; ?>
<?php if(!$approvedApps): ?><p class="muted">No approved members yet.</p><?php endif; ?></div></div>

<?php elseif($page==='players'):
$playerRows=rows($pdo,"SELECT * FROM players ORDER BY sort_order ASC,id ASC"); ?>
<div class="panel"><h2>Squad players (homepage spotlight)</h2><p class="muted">Player thapne bittikai homepage Player Spotlight slider ma aafai aauchha. Photo halda card babal dekhchha.</p>
<form method="post" enctype="multipart/form-data" action="<?=e(url('admin-player-save'))?>"><?=csrf_field()?>
<label>Player name<input name="name" required placeholder="Ahmed Musa"></label>
<label>Position<input name="position" placeholder="Forward"></label>
<label>Shirt number<input name="shirt_number" placeholder="7"></label>
<label>Country<input name="country" placeholder="Nigeria"></label>
<label>Player photo<input type="file" name="photo" accept="image/*"></label>
<label>Order (sano = pahila)<input type="number" name="sort_order" value="0"></label>
<button class="btn primary">Add player</button></form>
<div class="player-mini-grid"><?php foreach($playerRows as $pl): ?><div class="player-mini">
<?php if(!empty($pl['photo_path'])): ?><img src="<?=e(url($pl['photo_path']))?>" alt="" loading="lazy"><?php else: ?><span class="player-mini-logo"></span><?php endif; ?>
<b><?=e($pl['name'])?></b><small><?=e($pl['position'])?><?php if($pl['shirt_number']): ?> · #<?=e($pl['shirt_number'])?><?php endif; ?> · <?=e($pl['country'])?> · <?=$pl['is_active']?'showing':'hidden'?></small>
<form method="post" action="<?=e(url('admin-player-toggle'))?>" style="display:inline"><?=csrf_field()?><input type="hidden" name="player_id" value="<?=$pl['id']?>"><button class="btn small ghost"><?=$pl['is_active']?'Hide':'Show'?></button></form>
<form method="post" action="<?=e(url('admin-player-delete'))?>" style="display:inline" onsubmit="return confirm('Remove this player?')"><?=csrf_field()?><input type="hidden" name="player_id" value="<?=$pl['id']?>"><button class="btn small danger">Delete</button></form></div><?php endforeach; ?></div>
<?php if(!$playerRows): ?><p class="muted">No players yet — homepage ma Ahmed Musa default dekhchha.</p><?php endif; ?></div>

<?php elseif(in_array($page,['news','events','matches','polls'],true)):
$kind=['news'=>'news','events'=>'event','matches'=>'match','polls'=>'poll'][$page]; ?>
<div class="panel"><h2><?=e(ucfirst($page))?></h2>
<form method="post" enctype="multipart/form-data" action="<?=e(url('admin-save'))?>"><?=csrf_field()?><input type="hidden" name="kind" value="<?=$kind?>">
<label><?= $kind==='match'?'Opponent':($kind==='poll'?'Poll question':'Title') ?><input name="title" required></label>
<?php if($kind==='news'||$kind==='event'): ?><label>Photo (website ma fit hune gari aafai crop huncha)<input type="file" name="photo" accept="image/*"></label><label>Body<textarea name="body" rows="6"></textarea></label><?php endif; ?>
<?php if($kind==='event'): ?><label>Event date/time<input type="datetime-local" name="event_date"></label><?php endif; ?>
<?php if($kind==='match'): ?><label>Competition<input name="competition"></label><label>Venue<input name="venue"></label><label>Kickoff<input type="datetime-local" name="kickoff_at"></label><label>Status<select name="status"><option value="upcoming">Upcoming</option><option value="live">Live</option><option value="completed">Completed</option></select></label><?php endif; ?>
<?php if($kind==='poll'): ?><label>Option A<input name="option_a"></label><label>Option B<input name="option_b"></label><?php endif; ?>
<button class="btn primary">Publish / Save</button></form></div>
<?php if($kind==='news'||$kind==='event'): $existingPosts=rows($pdo,"SELECT * FROM posts WHERE type=? ORDER BY id DESC LIMIT 30",[$kind]); ?>
<div class="panel"><h2>Published <?=e($page)?> — photo halne / ferne</h2>
<?php foreach($existingPosts as $ep): ?><div class="application"><b><?=e($ep['title'])?></b><small><?=!empty($ep['image_path'])?'photo xa':'photo xaina'?></small>
<?php if(!empty($ep['image_path'])): ?><p><img src="<?=e(url($ep['image_path']))?>" alt="" style="max-width:320px;width:100%;aspect-ratio:16/9;object-fit:cover;border-radius:12px"></p><?php endif; ?>
<form method="post" action="<?=e(url('admin-v2'))?>" onsubmit="return confirm('Yo news delete garne ho?')" style="display:inline"><?=csrf_field()?><input type="hidden" name="action" value="delete-content"><input type="hidden" name="target_type" value="post"><input type="hidden" name="target_id" value="<?=$ep['id']?>"><input type="hidden" name="back" value="<?=$kind?>"><button class="btn small danger">Delete</button></form>
<details class="post-edit"><summary class="btn small ghost">✏️ Edit news</summary>
<form method="post" enctype="multipart/form-data" action="<?=e(url('admin-v2'))?>"><?=csrf_field()?><input type="hidden" name="action" value="post-edit"><input type="hidden" name="post_id" value="<?=$ep['id']?>">
<label>Title<input name="title" value="<?=e($ep['title'])?>" required></label>
<label>Photo (naya halda purano ferincha)<input type="file" name="photo" accept="image/*"></label>
<label>Body<textarea name="body" rows="8" required><?=e($ep['body'])?></textarea></label>
<button class="btn small primary">Save changes</button></form></details>
<form method="post" enctype="multipart/form-data" action="<?=e(url('admin-v2'))?>" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center"><?=csrf_field()?><input type="hidden" name="action" value="post-photo"><input type="hidden" name="post_id" value="<?=$ep['id']?>"><input type="file" name="photo" accept="image/*" required><button class="btn small primary">Save photo</button></form></div><?php endforeach; ?>
<?php if(!$existingPosts): ?><p class="muted">Nothing published yet.</p><?php endif; ?></div><?php endif; ?>

<?php elseif($page==='accounts'):
$members=rows($pdo,'SELECT id,name,email,role,created_at FROM users ORDER BY id DESC LIMIT 100'); ?>
<div class="panel"><h2>Accounts — member contact</h2><div class="table-scroll"><table><tr><th>Name</th><th>Email</th><th>Role</th><th>Joined</th></tr>
<?php foreach($members as $m): ?><tr><td><?=e($m['name'])?></td><td><?=e($m['email'])?></td><td><a class="btn small ghost" href="mailto:<?=e($m['email'])?>">Contact</a></td><td><?=e(date('d M Y',strtotime($m['created_at'])))?></td></tr><?php endforeach; ?>
</table></div></div>

<?php elseif($page==='football'): $matchRows=rows($pdo,"SELECT * FROM matches ORDER BY id DESC LIMIT 50"); ?>
<div class="panel"><h2>Standings</h2><form method="post" action="<?=e(url('admin-v2'))?>"><?=csrf_field()?><input type="hidden" name="action" value="standing">
<label>Season<input name="season" placeholder="2026"></label><label>Team<input name="team" required></label>
<label>Played<input type="number" name="played" value="0"></label><label>Won<input type="number" name="won" value="0"></label><label>Drawn<input type="number" name="drawn" value="0"></label><label>Lost<input type="number" name="lost" value="0"></label>
<label>Goals for<input type="number" name="goals_for" value="0"></label><label>Goals against<input type="number" name="goals_against" value="0"></label><label>Points<input type="number" name="points" value="0"></label>
<button class="btn primary small">Save standings row</button></form></div>
<div class="panel"><h2>Match timeline event</h2><form method="post" action="<?=e(url('admin-v2'))?>"><?=csrf_field()?><input type="hidden" name="action" value="match-event">
<label>Match<select name="match_id"><?php foreach($matchRows as $mr): ?><option value="<?=$mr['id']?>">Birgunj All Stars vs <?=e($mr['opponent'])?></option><?php endforeach; ?></select></label>
<label>Minute<input type="number" name="minute"></label><label>Type<select name="type"><option>goal</option><option>assist</option><option>yellow</option><option>red</option><option>substitution</option><option>note</option></select></label>
<label>Player<input name="player_name"></label><label>Detail<input name="detail"></label>
<button class="btn primary small">Add event</button></form></div>

<?php elseif($page==='gallery'): try{ $galleryItems=rows($pdo,"SELECT * FROM gallery_items ORDER BY id DESC LIMIT 100"); }catch(Throwable $e){ $galleryItems=[]; } ?>
<div class="panel"><h2>Gallery — official photo / video</h2><p class="muted">Game ko photo wa video hala, website ko Gallery page ma aafai dekhchha.</p>
<form method="post" enctype="multipart/form-data" action="<?=e(url('admin-v2'))?>"><?=csrf_field()?><input type="hidden" name="action" value="gallery-add">
<label>Title<input name="title" placeholder="Match day — Birgunj"></label>
<label>Photo / Video<input type="file" name="media" accept="image/*,video/mp4,video/webm" required></label>
<button class="btn primary small">Gallery ma hala</button></form></div>
<div class="panel"><h2>Gallery items</h2><div class="gallery-grid"><?php foreach($galleryItems as $g): ?><figure class="gallery-item"><?php if($g['media_type']==='video'): ?><video src="<?=e(url($g['file_path']))?>" controls preload="metadata"></video><?php else: ?><img src="<?=e(url($g['file_path']))?>" alt="<?=e($g['title'])?>" loading="lazy"><?php endif; ?><figcaption><?=e($g['title'])?></figcaption>
<form method="post" action="<?=e(url('admin-v2'))?>" onsubmit="return confirm('Delete garne ho?')"><?=csrf_field()?><input type="hidden" name="action" value="gallery-delete"><input type="hidden" name="id" value="<?=$g['id']?>"><button class="btn small danger">Delete</button></form></figure><?php endforeach; ?></div>
<?php if(!$galleryItems): ?><p class="muted">Gallery khali xa, pahilo photo hala.</p><?php endif; ?></div>

<?php elseif($page==='moderation'): $topics=rows($pdo,"SELECT t.*,COALESCE(NULLIF(t.display_name,''),u.name) AS name FROM forum_topics t JOIN users u ON u.id=t.user_id WHERE t.status<>'hidden' ORDER BY t.id DESC LIMIT 30"); $cmts=rows($pdo,"SELECT c.*,u.name FROM comments c JOIN users u ON u.id=c.user_id WHERE c.status='visible' ORDER BY c.id DESC LIMIT 30"); ?>
<div class="panel"><h2>Event check-in</h2><form method="post" action="<?=e(url('admin-v2'))?>"><?=csrf_field()?><input type="hidden" name="action" value="checkin"><label>Check-in code<input name="checkin_code" required></label><button class="btn primary small">Check in</button></form></div>
<div class="panel"><h2>Forum topics</h2><?php foreach($topics as $t): ?><div class="application"><b><?=e($t['title'])?></b><small><?=e($t['name'])?></small><form method="post" action="<?=e(url('admin-v2'))?>"><?=csrf_field()?><input type="hidden" name="action" value="delete-content"><input type="hidden" name="target_type" value="topic"><input type="hidden" name="target_id" value="<?=$t['id']?>"><button class="btn small danger" onclick="return confirm('Delete garne ho?')">Delete</button></form></div><?php endforeach; ?></div>
<div class="panel"><h2>Comments</h2><?php foreach($cmts as $c): ?><div class="application"><b><?=e($c['name'])?></b><p><?=e($c['body'])?></p><form method="post" action="<?=e(url('admin-v2'))?>"><?=csrf_field()?><input type="hidden" name="action" value="delete-content"><input type="hidden" name="target_type" value="comment"><input type="hidden" name="target_id" value="<?=$c['id']?>"><button class="btn small danger" onclick="return confirm('Delete garne ho?')">Delete</button></form></div><?php endforeach; ?></div>

<?php elseif($page==='shop'): ?>
<div class="panel"><h2>Add sponsor</h2><form method="post" action="<?=e(url('admin-v2'))?>"><?=csrf_field()?><input type="hidden" name="action" value="sponsor"><label>Name<input name="name" required></label><label>Website<input name="website"></label><label>Tier<input name="tier" placeholder="Main sponsor"></label><button class="btn primary small">Add sponsor</button></form>
<?php foreach(rows($pdo,"SELECT * FROM sponsors ORDER BY id DESC") as $spn): ?><div class="application"><b><?=e($spn['name'])?></b><small><?=e($spn['tier']??'')?></small>
<form method="post" action="<?=e(url('admin-v2'))?>"><?=csrf_field()?><input type="hidden" name="action" value="sponsor-delete"><input type="hidden" name="sponsor_id" value="<?=$spn['id']?>"><button class="btn small danger" onclick="return confirm('Delete this sponsor?')">Delete</button></form></div><?php endforeach; ?></div>
<div class="panel"><h2>Add merchandise</h2><form method="post" action="<?=e(url('admin-v2'))?>"><?=csrf_field()?><input type="hidden" name="action" value="merch"><label>Name<input name="name" required></label><label>Price NPR<input type="number" step="0.01" name="price"></label><label>Description<textarea name="description" rows="3"></textarea></label><button class="btn primary small">Add merchandise</button></form>
<?php foreach(rows($pdo,"SELECT * FROM merchandise ORDER BY id DESC") as $mer): ?><div class="application"><b><?=e($mer['name'])?></b><small>NPR <?=e(number_format((float)$mer['price']))?></small>
<form method="post" action="<?=e(url('admin-v2'))?>"><?=csrf_field()?><input type="hidden" name="action" value="merch-delete"><input type="hidden" name="merch_id" value="<?=$mer['id']?>"><button class="btn small danger" onclick="return confirm('Delete this merchandise?')">Delete</button></form></div><?php endforeach; ?></div>
<div class="panel"><h2>Advertisements</h2><p class="muted">Organization ko ad halne thau. Photo website ma fit hune gari dekhchha.</p>
<form method="post" enctype="multipart/form-data" action="<?=e(url('admin-v2'))?>"><?=csrf_field()?><input type="hidden" name="action" value="ad">
<label>Ad title<input name="title" required placeholder="Organization name"></label>
<label>Ad photo/banner<input type="file" name="photo" accept="image/*"></label>
<label>Link (click garda khulne)<input name="link_url" placeholder="https://..."></label>
<label>Placement<select name="placement"><option value="home">Homepage</option><option value="news">News page</option><option value="footer">Footer</option></select></label>
<button class="btn primary small">Publish advertisement</button></form>
<?php foreach(rows($pdo,"SELECT * FROM advertisements ORDER BY id DESC") as $ad): ?><div class="application"><b><?=e($ad['title'])?></b><small><?=e($ad['placement'])?> · <?=$ad['is_active']?'showing':'hidden'?></small>
<?php if(!empty($ad['image_path'])): ?><p><img src="<?=e(url($ad['image_path']))?>" alt="" style="max-width:320px;width:100%;aspect-ratio:16/6;object-fit:cover;border-radius:12px"></p><?php endif; ?>
<form method="post" action="<?=e(url('admin-v2'))?>"><?=csrf_field()?><input type="hidden" name="action" value="ad-delete"><input type="hidden" name="ad_id" value="<?=$ad['id']?>"><button class="btn small danger" onclick="return confirm('Delete this advertisement?')">Delete</button></form></div><?php endforeach; ?></div>

<?php elseif($page==='ads'): redirect('admin?page=shop'); ?>
<?php elseif($page==='logs'): $logs=rows($pdo,"SELECT l.*,u.name FROM activity_logs l LEFT JOIN users u ON u.id=l.user_id ORDER BY l.id DESC LIMIT 100"); ?>
<div class="panel"><h2>Activity logs</h2><div class="table-scroll"><table><tr><th>When</th><th>User</th><th>Action</th><th>Detail</th></tr>
<?php foreach($logs as $l): ?><tr><td><?=e($l['created_at'])?></td><td><?=e($l['name']??'')?></td><td><?=e($l['action'])?></td><td><?=e($l['detail']??'')?></td></tr><?php endforeach; ?></table></div></div>

<?php elseif($page==='settings'): $mc=mail_config(); ?>
<div class="panel"><h2>Website &amp; SEO settings</h2><form method="post" action="<?=e(url('admin-v2'))?>"><?=csrf_field()?><input type="hidden" name="action" value="seo-settings">
<label>Site name<input name="site_name" value="<?=e(setting($pdo,'site_name','Birgunj All Stars Fan Club'))?>"></label>
<label>Tagline<input name="site_tagline" value="<?=e(setting($pdo,'site_tagline',''))?>"></label>
<label>SEO description<input name="seo_description" value="<?=e(setting($pdo,'seo_description',''))?>"></label>
<label>OTP — naya user register garda<select name="otp_register"><option value="1" <?=setting($pdo,'otp_register','1')==='1'?'selected':''?>>On — OTP magchha</option><option value="0" <?=setting($pdo,'otp_register','1')!=='1'?'selected':''?>>Off</option></select></label>
<label>OTP — admin login garda harek choti<select name="otp_admin"><option value="0" <?=setting($pdo,'otp_admin','0')!=='1'?'selected':''?>>Off — sidhai panel khulchha</option><option value="1" <?=setting($pdo,'otp_admin','0')==='1'?'selected':''?>>On — harek choti OTP</option></select></label>
<label>Fan of the Month<input name="fan_of_month" value="<?=e(setting($pdo,'fan_of_month',''))?>"></label>
<button class="btn primary small">Save website settings</button></form>
<p style="margin-top:16px"><a class="btn ghost small" href="<?=e(url('admin-backup'))?>">Download database backup (SQL)</a></p></div>
<div class="panel"><h2>Email / Gmail SMTP settings</h2>
<p class="muted">Card email, member OTP ra admin OTP sabai <b>birgunjallstarfanclub@gmail.com</b> bata janchha. Tesko lagi tyo Gmail ma 2-Step Verification on garera <b>App Password</b> banaunu parchha (Google Account &gt; Security &gt; App passwords). Tyo 16-character password yaha hala — chat ma kahile napathau.</p>
<p>Status: <?=smtp_configured()?'<b>Gmail SMTP connected.</b>':'<b>SMTP not set up yet.</b> Setup nagaresamma OTP aaudaina ra card email fail huna sakchha.'?></p>
<form method="post" action="<?=e(url('admin-settings'))?>"><?=csrf_field()?>
<label>Gmail address<input name="smtp_user" value="<?=e($mc['smtp_user'])?>"></label>
<label>Gmail App Password (khali chhode puranai baschha)<input type="password" name="smtp_pass" placeholder="xxxx xxxx xxxx xxxx" autocomplete="new-password"></label>
<label>Test email pathaune address (optional)<input type="email" name="test_email" placeholder="your@email.com"></label>
<button class="btn primary">Save settings</button></form></div>
<?php endif; ?>
</section>
<?php else: ?><section class="section"><h1>Page not found</h1><a href="<?=e(url('home'))?>">Return home</a></section><?php endif; ?>
<section class="section collab-section"><div class="collab-card"><span class="eyebrow">FOR COLLABORATION &amp; SPONSORSHIP</span><h2>Partner with Birgunj All Stars Fan Club</h2><p>Brand collaboration, sponsorship ra advertisement ko lagi sidhai email garnus.</p><a class="btn primary collab-mail" href="mailto:birgunjallstarfanclub@gmail.com?subject=Collaboration%20%2F%20Sponsorship%20-%20Birgunj%20All%20Stars%20Fan%20Club">✉️ Mail us</a></div></section></main><footer><div class="footer-inner"><div><a class="brand" href="<?=e(url('home'))?>"><span class="club-logo" role="img" aria-label="Birgunj All Stars logo"></span><span>BIRGUNJ <b>ALL STARS</b><small>FAN COMMUNITY</small></span></a><p>One city. One passion. One family.<br>Fan club: <a href="https://www.instagram.com/birgunjfc_fanclub" target="_blank" rel="noopener" style="color:#e8cf9a;font-weight:700">@birgunjfc_fanclub &#8599;</a><br>Main club: <a href="https://www.instagram.com/birgunjallstarsfc" target="_blank" rel="noopener" style="color:#e8cf9a;font-weight:700">@birgunjallstarsfc &#8599;</a></p></div><div class="footer-note"><?=e(setting($pdo,'authorization_notice','Independent supporter community.'))?><br>© <?=date('Y')?> Fan Community</div></div></footer><script src="<?=e(url('assets/app.js?v=31&x=6'))?>"></script></body></html>
