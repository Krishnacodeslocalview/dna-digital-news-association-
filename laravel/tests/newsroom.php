<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

sendRequest('GET','/?language=en',json:false);
Http::swap(new \Illuminate\Http\Client\Factory);
Http::preventStrayRequests();
Http::fake(['www.google.com/recaptcha/api/siteverify'=>Http::response(['success'=>true,'hostname'=>'localhost'])]);
$login = function ($email,$pass,$expected=200) use ($captchaRequest) {
    sendRequest('GET','/admin/login',json:false);
    status(sendRequest('POST','/api/auth/login',['email'=>$email,'password'=>$pass]+$captchaRequest),$expected,'Newsroom login');
};
$login('test@example.test',$newPassword);
$adminPage = sendRequest('GET','/admin',json:false);
verify(str_contains($adminPage->getContent(),'/admin/users'),'No staff link');
status(sendRequest('GET','/admin/users',json:false),200,'Owner staff page');
$section = DB::table('news_categories')->insertGetId(['name'=>'Desk','slug'=>'desk']);
$make = fn($title,$category)=>DB::table('news')->insertGetId([
    'title'=>$title,'content'=>'Story for '.$title,'author_id'=>1,'category_id'=>$category,
    'status'=>'published','published_at'=>now()->subMinute(),'revision'=>1,'image'=>$secondImage,
]);
$assigned = $make('Assigned',$section);
$single = $make('Single',null);
$blocked = $make('Restricted',null);
$pass = bin2hex(random_bytes(12));
$account = ['email'=>'editor@example.test','name'=>'Desk Editor','role'=>'admin','active'=>1,
    'permissions'=>['create','edit'],'categories'=>[$section],'articles'=>[$single]];
$created = sendRequest('POST','/admin/users',$account+['password'=>$pass,'password_confirmation'=>$pass]);
status($created,201,'Create editor');
$editorId = json($created)['id'];
status(sendRequest('GET','/admin/users?edit='.$editorId,json:false),200,'Edit staff page');
$ownerCookies=$cookies;
$cookies=[];
sendRequest('GET','/admin/login',json:false);
$login($account['email'],$pass);
$desk=sendRequest('GET','/admin',json:false);
status($desk,200,'Limited desk');
verify(!str_contains($desk->getContent(),'User Management'),'Staff management exposed');
$visible=json(sendRequest('GET','/api/admin/news'));
verify(count($visible)===2 && !array_diff([$assigned,$single],array_column($visible,'id')),'Wrong scoped articles');
$publicIds=array_column(json(sendRequest('GET','/api/news')),'id');
verify(count($publicIds)===2 && !in_array($blocked,$publicIds),'Unassigned record in public feed');
$catalog=json(sendRequest('GET','/api/news-catalog'));
verify($catalog['articles']['total']===2,'Scope missing in catalog');
foreach (['/admin/users','/api/admin/users','/admin/translations/'.$blocked,'/admin/contact'] as $url) {
    status(sendRequest('GET',$url),403,$url);
}
foreach (['/api/news/'.$blocked,'/news/'.$blocked.'/restricted','/media/news/'.$blocked,
    '/media/news/'.$blocked.'?preview=1'] as $url) status(sendRequest('GET',$url),404,$url);
status(sendRequest('GET','/news/'.$assigned.'/assigned',json:false),200,'Assigned article');
status(sendRequest('GET','/media/news/'.$single),200,'Assigned photo');
status(sendRequest('POST','/admin/users/'.$editorId,['role'=>'super_admin']),403,'No promotion');
status(sendRequest('PUT','/api/news/'.$blocked,['title'=>'Changed']),404,'No unauthorized edit');
status(sendRequest('DELETE','/api/news/'.$assigned),403,'No delete permission');
status(sendRequest('PUT','/api/news/'.$assigned,['title'=>'Changed']),403,'Protect published story');
status(sendRequest('POST','/api/news',['title'=>'New draft','content'=>'Text','categoryId'=>$section]),201,'Scoped draft');
$staffCookies=$cookies;
$cookies=$ownerCookies;
$limited=array_replace($account,['articles'=>[],'categories'=>[],'permissions'=>[]]);
status(sendRequest('POST','/admin/users/'.$editorId,$limited),200,'Revoke');
$ownerCookies=$cookies;
$cookies=$staffCookies;
status(sendRequest('GET','/api/admin/news'),401,'Revoked session');
$login($account['email'],$pass);
verify(json(sendRequest('GET','/api/admin/news'))===[],'Revoked assignments still visible');
$staffCookies=$cookies;
$cookies=$ownerCookies;
$limited['active']=0;
status(sendRequest('POST','/admin/users/'.$editorId,$limited),200,'Disable');
$ownerCookies=$cookies;
$cookies=$staffCookies;
status(sendRequest('GET','/api/admin/news'),401,'Disabled session');
$login($account['email'],$pass,401);
$cookies=$ownerCookies;
$newPass=bin2hex(random_bytes(12));
$limited['active']=1;
$limited['role']='super_admin';
status(sendRequest('POST','/admin/users/'.$editorId,$limited+['password'=>$newPass,'password_confirmation'=>$newPass]),200,'Reactivate and reset');
status(sendRequest('POST','/admin/users/1',$limited),403,'Prevent self-promotion or lockout');
$cookies=[];
$login($account['email'],$pass,401);
$login($account['email'],$newPass);
status(sendRequest('GET','/admin/users?q=Desk&status=active&role=super_admin',json:false),200,'Promoted owner');
status(sendRequest('POST','/api/auth/logout'),204,'End staff test');
foreach (['/','/members','/news'] as $path) {
    $html=sendRequest('GET',$path,json:false)->getContent();
    verify(!str_contains($html,'#compliance') && !str_contains($html,'#join-rules'),'Rules still visible');
}
echo "Passed staff provisioning, assigned articles, URL and API protection, revocation and deactivation.\n";
