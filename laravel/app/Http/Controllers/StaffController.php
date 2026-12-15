<?php

namespace App\Http\Controllers;

use App\Models\News;
use App\Models\NewsCategory;
use App\Models\NewsroomAccess;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class StaffController
{
    public function index(Request $request)
    {
        $filter = $request->validate([
            'q'=>'nullable|string|max:120','status'=>'nullable|in:active,inactive',
            'role'=>'nullable|in:admin,super_admin','edit'=>'nullable|integer|min:1',
        ]);
        $users = User::with('access')->whereHas('access', function ($q) use ($filter) {
            if (!empty($filter['role'])) $q->where('role',$filter['role']);
            if (!empty($filter['status'])) $q->where('active',$filter['status']==='active');
        });
        if (!empty($filter['q'])) {
            $term = '%'.$filter['q'].'%';
            $users->where(fn($q)=>$q->where('name','like',$term)->orWhere('email','like',$term));
        }
        $editing = isset($filter['edit']) ? User::with('access')->whereHas('access')->findOrFail($filter['edit']) : null;
        return response()->view('news.staff', [
            'users'=>$users->orderBy('name')->paginate(20)->withQueryString(),
            'editing'=>$editing, 'actions'=>NewsroomAccess::ACTIONS,
            'articles'=>News::orderByDesc('id')->get(['id','title']),
            'categories'=>NewsCategory::orderBy('name')->get(['id','name']),
        ])->header('Cache-Control','private, no-store');
    }

    public function save(Request $request, ?int $id = null)
    {
        abort_if($id === (int)$request->user()->id,403,'Use your profile to update your own account.');
        $request->merge(['email'=>is_string($request->email) ? strtolower(trim($request->email)) : null]);
        // A truncated form must never silently revoke the missing assignments.
        if (!$request->isJson()) $request->validate(['complete'=>'required|accepted']);
        $data = $request->validate([
            'name'=>'required|string|max:100','email'=>['required','email:rfc','max:190',Rule::unique('users')->ignore($id)],
            'role'=>'required|in:admin,super_admin','active'=>'required|boolean',
            'password'=>[$id ? 'nullable' : 'required','string','min:12','max:72','confirmed'],
            'permissions'=>'sometimes|array','permissions.*'=>['string','distinct',Rule::in(NewsroomAccess::ACTIONS)],
            'articles'=>'sometimes|array','articles.*'=>'integer|distinct|exists:news,id',
            'categories'=>'sometimes|array','categories.*'=>'integer|distinct|exists:news_categories,id',
        ]);
        $password = $data['password'] ?? '';
        abort_if(strlen($password)>72 || str_contains($password,"\0"),422,'Invalid password length or characters.');
        $hash = $password !== '' ? Hash::make($password) : null;
        $saved = DB::transaction(function () use ($request,$id,$data,$hash) {
            // Serialize staff edits and recheck the acting owner before changing access.
            $actor = NewsroomAccess::lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->owner(),403);
            $user = $id ? User::whereHas('access')->lockForUpdate()->findOrFail($id) : new User;
            $user->timestamps = \Illuminate\Support\Facades\Schema::hasColumn('users','created_at');
            $user->name = $data['name'];
            $user->email = $data['email'];
            $user->role = 'admin';
            $user->auth_version = (int)$user->auth_version + 1;
            if ($hash) $user->password = $hash;
            $user->save();
            $access = NewsroomAccess::find($user->id) ?? new NewsroomAccess;
            $access->user_id = $user->id;
            $access->role = $data['role'];
            $access->active = $data['active'];
            $access->permissions = $data['permissions'] ?? [];
            $access->save();
            foreach (['category'=>'categories','article'=>'articles'] as $kind=>$field) {
                $access->assignments($kind)->delete();
                $rows = array_map(fn($item)=>['user_id'=>$user->id,'item_id'=>$item], $data[$field] ?? []);
                if ($rows) DB::table("newsroom_{$kind}_access")->insert($rows);
            }
            return $user->id;
        }, 3);
        return $request->expectsJson() ? response()->json(['id'=>$saved],$id ? 200 : 201)
            : redirect('/admin/users')->with('notice','Account saved. Changes apply immediately.');
    }
}
