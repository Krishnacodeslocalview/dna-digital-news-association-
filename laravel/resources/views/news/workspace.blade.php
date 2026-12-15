<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Newsroom | Digital News Association</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f3f6f9;color:#142e43;font:16px/1.5 system-ui}
nav,header,.filters{display:flex;gap:14px;align-items:center;flex-wrap:wrap}
nav{background:#102f43;color:white;padding:14px max(4%,(100% - 1100px)/2)}
nav strong{margin-right:auto}nav a{color:white}nav img{width:44px}
main{width:min(1100px,94%);margin:30px auto}header{justify-content:space-between}
h1,h2,h3{margin:0 0 12px;line-height:1.2}small{color:#16655f;font-weight:700;text-transform:uppercase;letter-spacing:.1em}
a{color:#125576;font-weight:600}form,.scroll,details,.panel{margin:18px 0;border-radius:14px;background:white;padding:clamp(14px,3vw,26px);border:1px solid #dde5eb}
.scroll,.choices{overflow:auto}.choices{max-height:230px}fieldset{min-width:0;border:1px solid #ccdbe0;border-radius:10px}
table{width:100%;text-align:left;border-collapse:collapse}td,th{padding:14px;border-bottom:1px solid #dae4ea}th{background:#edf4f7}
input,select,textarea,button,.action{font:inherit;border-radius:8px;border:1px solid #bfd0d8;padding:10px;max-width:100%}
button,.action{background:#153e54;color:white;font-weight:600;cursor:pointer;text-decoration:none;border:0;padding:11px 18px}
button:hover,.action:hover{background:#21677b}label,summary{display:block;font-weight:600;cursor:pointer;margin:6px 0}
label :is(input:not([type=checkbox]),textarea,select){display:block;width:100%;margin-top:6px}
.fields{display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr));margin-bottom:16px}
[role=alert],#status{color:#982539}#status:empty{display:none}#status{position:sticky;top:0;padding:12px;background:#fff5e9;z-index:5}
article{overflow-wrap:anywhere}article img{max-width:100%;max-height:400px}pre{white-space:pre-wrap;font:inherit}
</style></head><body>
<nav><img alt="DNA" src="/logo.png.png"><strong>DNA Newsroom</strong><a href="/admin">Dashboard</a><a href="/news">Public news</a>
@if(auth()->user()->access->owner())<a href="/admin/users">Users</a>@else<a href="#profile">Profile</a><a href="#settings">Settings</a>@endif
<button id="logout">Sign out</button></nav>
<main><div id="status" role="status"></div>@yield('workspace')</main>
<script>
async function api(path,method='GET',data) {
    const response = await fetch(path,{method,headers:{Accept:'application/json','X-CSRF-TOKEN':@json(csrf_token())},body:data});
    if(response.status===401)location.replace('/admin/login');
    if(response.status===204)return;
    const result=await response.json();
    if(!response.ok)throw Error(result.error||result.message||'Request failed');
    return result;
}
window.addEventListener('unhandledrejection',e=>document.querySelector('#status').textContent=e.reason.message);
document.querySelector('#logout').onclick=async()=>{await api('/api/auth/logout','POST');location.replace('/admin/login')};
</script>
@yield('scripts')
</body></html>
