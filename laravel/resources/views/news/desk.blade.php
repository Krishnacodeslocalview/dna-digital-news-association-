@extends('admin.layout')
@section('title','Dashboard')
@php($access = auth()->user()->access)
@php($canCreate = $access->allows('create') && $access->assignments('category')->exists())
@section('deskNavigation')
@foreach(['dashboard-home'=>['th-large','Dashboard'],'manage-news'=>['newspaper','Manage News'],
          'editor'=>['plus-circle','Add New Article'],'published'=>['check-circle','Published Articles'],
          'drafts'=>['file-alt','Draft Articles'],'scheduled'=>['clock','Scheduled Articles'],
          'profile'=>['user-circle','Admin Profile'],'settings'=>['cog','Settings']] as $key=>[$icon,$label])
    @continue($key==='editor' && !$canCreate)
    <a href="#{{ $key }}" title="{{ $label }}"><i class="fas fa-{{ $icon }}" aria-hidden="true"></i><span>{{ $label }}</span></a>
@endforeach
@endsection
@section('content')
<style>
#stories {display:grid;gap:16px;margin-top:16px}
.story {overflow-wrap:anywhere;scroll-margin-top:100px}
.story img {max-width:100%;max-height:420px;margin-block:12px}
.story summary {cursor:pointer;font-weight:600;color:var(--navy);margin-block:12px}
.story button {margin:8px 8px 0 0}
#status:empty {display:none}
.dashboard-main [hidden]{display:none!important}
</style>
<p id="status" class="admin-status" role="status"></p>
<section id="dashboard-home" class="dashboard-view">
    <div class="dashboard-heading"><div><h1>Dashboard</h1><p>{{ auth()->user()->name }} · Overview of your assigned news</p></div>
    @if($canCreate)<a class="btn btn-primary" id="new" href="#editor">+ New article</a>@endif
    </div>
          <dl class="admin-metrics" id="article-metrics" >
            <div><i class="fas fa-newspaper" aria-hidden="true"></i><dt>Total articles</dt><dd id="total-articles">&mdash;</dd></div>
            <div><i class="fas fa-check-circle" aria-hidden="true"></i><dt>Published articles</dt><dd id="published-articles">&mdash;</dd></div>
            <div><i class="fas fa-file-alt" aria-hidden="true"></i><dt>Draft articles</dt><dd id="draft-articles">&mdash;</dd></div>
            <div><i class="fas fa-clock" aria-hidden="true"></i><dt>Scheduled articles</dt><dd id="scheduled-articles">&mdash;</dd></div>
            <div><i class="fas fa-history" aria-hidden="true"></i><dt>Updated in the last 7 days</dt><dd id="updated-articles">&mdash;</dd></div>
          </dl>
          <section class="admin-card latest-news" aria-labelledby="latest-heading">
            <h2 id="latest-heading">Latest News</h2>
            <ul id="latest-news-list" aria-live="polite"><li class="muted">Loading articles…</li></ul>
          </section>
        </section>


<section id="manage-news" class="dashboard-view" hidden>
    <div class="dashboard-heading"><h1 id="news-title">Manage News</h1>
    <label>Search assigned news <input id="search" type="search" placeholder="Title, author or category"></label></div>
    <div id="stories"></div><p id="empty" hidden>No matching articles.</p>
</section>
@if($access->allows('edit') || $access->allows('create'))
<form class="admin-card form-stack" hidden id="editor">
<h2>Article editor</h2>
<label>Headline<input required maxlength="255" name="title"></label>
<label>Article<textarea name="content" rows="10" required maxlength="100000"></textarea></label>
<div class="admin-grid"><label>Category<select name="categoryId"></select></label>
<label>Featured image<input type="file" accept="image/jpeg,image/webp,image/png" name="image"></label></div>
<button class="btn btn-primary" value="draft">Save draft</button>
@if($access->allows('publish'))<button class="btn btn-primary" value="published">Publish</button>@endif
<button class="btn btn-primary" type="button" id="cancel">Cancel</button>
</form>
@endif
<section class="admin-card" id="profile" hidden><h2>My profile</h2><form method="post" class="form-stack">
<label>Name<input name="name" required></label><label>About<textarea name="description"></textarea></label>
<label>Photo<input type="file" name="image" accept="image/jpeg,image/webp,image/png"></label><button class="btn btn-primary">Save profile</button></form></section>
<section class="admin-card" id="settings" hidden><h2>Account settings</h2><form method="post" class="form-stack">
<label>Current password<input required type="password" name="currentPassword" autocomplete="current-password"></label>
<label>New password<input required type="password" minlength="12" name="newPassword" autocomplete="new-password"></label><button class="btn btn-primary">Change password</button>
</form></section>

@endsection
@section('scripts')
<script type="module">
import { renderLatestNews } from '/assets/js/admin-latest.js';
import { renderArticleBody } from '/article-format.mjs';
const get=id=>document.getElementById(id), editor=get('editor');
async function api(path,method='GET',body) {
    const response=await fetch(path,{method,body,headers:{
        Accept:'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content
    }});
    if(response.status===401)location.replace('/admin/login');
    if(response.status===204)return;
    const result=await response.json();
    if(!response.ok)throw Error(result.error||result.message||'Request failed');
    return result;
}
window.addEventListener('unhandledrejection',event=>get('status').textContent=event.reason.message);
const categories=await api('/api/news-categories');
function edit(item) {
    for(const panel of panels)panel.hidden=true;
    editor.reset();
    editor.hidden=false;
    editor.elements.title.value=item?.title||'';
    editor.elements.content.value=item?.content||'';
    const select=editor.elements.categoryId;
    select.replaceChildren(...categories.map(c=>new Option(c.name,c.id)));
    select.disabled=!!item && !categories.some(c=>c.id===item.categoryId);
    if(select.disabled)select.replaceChildren(new Option(item.category||'Uncategorized',''));
    else if(item)select.value=item.categoryId;
    editor.onsubmit=async e=>{
        e.preventDefault();
        const data=new FormData(editor);
        data.set('status',e.submitter.value);
        data.set('contentFormat',item?.contentFormat||'text');
        if(item)data.set('_method','PUT');
        if(!data.get('image').size)data.delete('image');
        await api('/api/news'+(item?'/'+item.id:''),'POST',data);
        location.replace('/admin#manage-news');
        location.reload();
    };
    editor.scrollIntoView();editor.elements.title.focus();
}
const panels=['dashboard-home','manage-news','profile','settings'].map(get);
const links=[...document.querySelectorAll('.sidebar-nav a')];
function navigate(){
    const key=location.hash.slice(1) || (location.pathname==='/admin/news'?'manage-news':'dashboard-home');
    const page=links.some(a=>a.hash==='#'+key)?key:'dashboard-home';
    for(const a of links){
        if(a.hash==='#'+page)a.setAttribute('aria-current','page');
        else a.removeAttribute('aria-current');
    }
    const filter={published:'published',drafts:'draft',scheduled:'scheduled'}[page];
    for(const panel of panels)panel.hidden=panel.id!==(filter?'manage-news':page);
    if(editor)editor.hidden=true;
    if(page==='editor')edit(null);
    get('news-title').textContent=filter?links.find(a=>a.hash==='#'+page).textContent:'Manage News';
    const search=get('search').value.trim().toLowerCase();
    let count=0;
    for(const card of get('stories').children){
        card.hidden=!!((filter && card.dataset.status!==filter)||!card.dataset.search.includes(search));
        if(!card.hidden)count++;
    }
    get('empty').hidden=count>0;
}
get('search').oninput=navigate;
window.addEventListener('hashchange',()=>{navigate();window.scrollTo(0,0)});
for(const link of links)link.onclick=()=>{
    get('search').value='';
    if(!get('sidebar-scrim').hidden)get('sidebar-scrim').click();
    if(link.hash===location.hash)navigate();
};
if(editor)get('cancel').onclick=()=>{location.hash='manage-news';navigate()};
const items=await api('/api/admin/news').catch(error=>{
    get('latest-news-list').textContent='Could not load articles.';
    throw error;
});
get('total-articles').textContent=items.length;
for(const status of ['published','draft','scheduled']){
    get(status+'-articles').textContent=items.filter(i=>i.status===status).length;
}
get('updated-articles').textContent=items.filter(i=>Date.parse(i.updatedAt)>Date.now()-7*86400000).length;
renderLatestNews(items, item=>{
    get('search').value='';
    location.hash='manage-news';
    navigate();
    const card=get('story-'+item.id);
    card.querySelector('details').open=true;
    card.querySelector('summary').focus();
    card.scrollIntoView({block:'start'});
});
for(const item of items) {
    const card=document.createElement('article');
    card.className='admin-card story';
    card.id='story-'+item.id;
    card.dataset.status=item.status;
    card.dataset.search=[item.title,item.author,item.category].join(' ').toLowerCase();
    const add=(tag,text)=>{const el=document.createElement(tag);el.textContent=text;card.append(el);return el};
    add('small',[item.status,item.category,item.author].filter(Boolean).join(' · '));
    add('h2',item.title);
    const holder=document.createElement('div');
    if(item.imageUrl){
        const image=add('img','');
        image.alt='';
        image.loading='lazy';
        image.src=item.imageUrl;
        holder.append(image);
    }
    const details=add('details','');
    const summary=document.createElement('summary');
    summary.textContent='Read article';
    const body=document.createElement('div');
    renderArticleBody(body,item.content,item.contentFormat);
    details.append(summary,holder,body);
    @if($access->allows('edit'))
    if(item.status==='draft'||@json($access->allows('publish')))add('button','Edit').onclick=()=>edit(item);
    @endif
    @if($access->allows('delete'))
    add('button','Delete').onclick=async()=>{if(confirm('Delete this article?')){await api('/api/news/'+item.id,'DELETE');location.reload()}};
    @endif
    for(const button of card.querySelectorAll('button'))button.className='btn btn-outline-dark';
    get('stories').append(card);
}
navigate();
const profile=await api('/api/admin/profile');
for(const key of ['name','description'])get('profile').querySelector('[name='+key+']').value=profile[key];
for(const [id,path] of [['profile','profile'],['settings','password']]){
    const form=get(id).querySelector('form');
    form.onsubmit=async e=>{
        e.preventDefault();
        const data=new FormData(form);
        data.set('_method','PUT');
        if(!data.get('image')?.size)data.delete('image');
        await api('/api/admin/'+path,'POST',data);
        if(id==='settings')location.replace('/admin/login');
        else get('status').textContent='Profile saved.';
    };
}
</script>
@endsection
