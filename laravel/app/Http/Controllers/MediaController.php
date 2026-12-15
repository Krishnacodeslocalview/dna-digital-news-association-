<?php
namespace App\Http\Controllers;

use App\Models\News;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MediaController
{
    public function show(Request $request, string $category, int $id)
    {
        $user = $request->user();
        $admin = $user?->role === 'admin' && User::where('role', 'admin')->count() === 1
            && (int) $request->session()->get('auth_version', -1) === (int) $user->auth_version;
        if ($category === 'news') {
            if ($request->has('preview')) {
                $image = News::published()->whereKey($id)->value('image');
                abort_unless($image, 404);
                return \App\Services\NewsPreview::response($image);
            }
            $data = ($admin ? News::query() : News::published())->whereKey($id)->value('image');
        } else {
            abort_unless($category === 'authors', 404);
            abort_unless($admin || News::published()->where('author_id', $id)->exists(), 404);
            $data = DB::table('admin_profiles')->where('user_id', $id)->value('profile_photo');
        }
        abort_unless($data, 404);
        return response($data, 200, ['Content-Type' => 'image/webp', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}

