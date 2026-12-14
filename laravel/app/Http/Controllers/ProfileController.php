<?php
namespace App\Http\Controllers;

use App\Services\ImageUpload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProfileController
{
    public function read(Request $request)
    {
        $user = $request->user();
        $profile = DB::table('admin_profiles')->where('user_id', $user->id)
            ->select('admin_name', 'description')->selectRaw('profile_photo IS NOT NULL AS has_photo')->first();
        return [
            'name' => $profile?->admin_name ?? $user->name, 'email' => $user->email,
            'description' => $profile?->description ?? '',
            'photoUrl' => $profile?->has_photo ? '/media/authors/'.$user->id : null
        ];
    }

    public function save(Request $request, ImageUpload $images)
    {
        $data = $request->validate(['name' => 'required|string|max:120', 'description' => 'nullable|string|max:2000']);
        $image = $images->encode($request);
        $remove = $request->boolean('removeImage');
        abort_if($remove && $image !== null, 422, 'Choose replacement or removal.');
        $fields = ['admin_name' => $data['name'], 'description' => $data['description'] ?? ''];
        if ($image !== null || $remove) $fields['profile_photo'] = $image;
        DB::table('admin_profiles')->updateOrInsert(['user_id' => $request->user()->id], $fields);
        return $this->read($request);
    }
}

