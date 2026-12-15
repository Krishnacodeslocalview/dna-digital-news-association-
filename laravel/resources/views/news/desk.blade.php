@extends('news.workspace')
@section('workspace')
@php($access = auth()->user()->access)
<header><div><small>Admin · {{ auth()->user()->name }}</small><h1>Assigned news</h1></div><strong id="count"></strong></header>
@if($access->allows('create') && $access->assignments('category')->exists())<button id="new">+ Add news</button>@endif
@if($access->allows('edit') || $access->allows('create'))
<form hidden id="editor">
<h2>Article editor</h2>
<label>Headline<input required maxlength="255" name="title"></label>
<label>Article<textarea name="content" rows="10" required maxlength="100000"></textarea></label>
<div class="fields"><label>Category<select name="categoryId"></select></label>
<label>Featured image<input type="file" accept="image/jpeg,image/webp,image/png" name="image"></label></div>
<button value="draft">Save draft</button>
@if($access->allows('publish'))<button value="published">Publish</button>@endif
<button type="button" id="cancel">Cancel</button>
</form>
@endif
<div id="stories"></div>
<details id="profile"><summary>My profile</summary><form>
<label>Name<input name="name" required></label><label>About<textarea name="description"></textarea></label>
<label>Photo<input type="file" name="image" accept="image/jpeg,image/webp,image/png"></label><button>Save profile</button></form></details>
<details id="settings"><summary>Account settings</summary><form>
<label>Current password<input required type="password" name="currentPassword" autocomplete="current-password"></label>
<label>New password<input required type="password" minlength="12" name="newPassword" autocomplete="new-password"></label><button>Change password</button>
</form></details>
@endsection
@section('scripts')
<script type="module">
import { renderArticleBody } from '/article-format.mjs';
const get=id=>document.getElementById(id), editor=get('editor');
const categories=await api('/api/news-categories');
function edit(item) {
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
        location.reload();
    };
    editor.scrollIntoView();editor.elements.title.focus();
}
if(get('new'))get('new').onclick=()=>edit(null);
if(editor)get('cancel').onclick=()=>editor.hidden=true;
const items=await api('/api/admin/news');
get('count').textContent=items.length+' stories · '+items.filter(i=>i.status==='draft').length+' drafts';
if(!items.length)get('stories').textContent='No articles assigned yet.';
for(const item of items) {
    const card=document.createElement('article');
    card.className='panel';
    const add=(tag,text)=>{const el=document.createElement(tag);el.textContent=text;card.append(el);return el};
    add('small',[item.status,item.category,item.author].filter(Boolean).join(' · '));
    add('h2',item.title);
    if(item.imageUrl){
        const image=add('img','');
        image.alt='';
        image.loading='lazy';
        image.src=item.imageUrl;
    }
    const details=add('details','');
    const summary=document.createElement('summary');
    summary.textContent='Read article';
    const body=document.createElement('div');
    renderArticleBody(body,item.content,item.contentFormat);
    details.append(summary,body);
    @if($access->allows('edit'))
    if(item.status==='draft'||@json($access->allows('publish')))add('button','Edit').onclick=()=>edit(item);
    @endif
    @if($access->allows('delete'))
    add('button','Delete').onclick=async()=>{if(confirm('Delete this article?')){await api('/api/news/'+item.id,'DELETE');location.reload()}};
    @endif
    get('stories').append(card);
}
const profile=await api('/api/admin/profile');
for(const key of ['name','description'])get('profile').querySelector('[name='+key+']').value=profile[key];
for(const [id,path] of [['profile','profile'],['settings','password']]){
    if(location.hash==='#'+id)get(id).open=true;
    document.querySelector('a[href="#'+id+'"]')?.addEventListener('click',()=>get(id).open=true);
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
