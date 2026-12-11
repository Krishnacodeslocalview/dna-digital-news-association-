<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ContactController
{
    public function show()
    {
        return view('contact');
    }

    public function send(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email:rfc|max:254',
            'message' => 'required|string|max:5000',
        ], [
            'name.*' => __('public.invalid_name'),
            'email.*' => __('public.invalid_email'),
            'message.*' => __('public.invalid_message'),
        ]);

        DB::table('dna_contact_messages')->insert($validated + ['created_at' => now()]);

        return redirect('/contact')->with('contact_received', true);
    }

    public function inbox()
    {
        $filters = request()->validate([
            'q' => 'nullable|string|max:160',
            'period' => 'nullable|in:all,7,30',
        ]);
        $query = DB::table('dna_contact_messages');
        $search = trim($filters['q'] ?? '');
        if ($search !== '') {
            $term = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(fn ($matches) => $matches
                ->whereRaw("name LIKE ? ESCAPE '!'", [$term])
                ->orWhereRaw("email LIKE ? ESCAPE '!'", [$term])
                ->orWhereRaw("message LIKE ? ESCAPE '!'", [$term]));
        }
        $period = $filters['period'] ?? 'all';
        if ($period !== 'all') {
            $query->where('created_at', '>=', now()->subDays((int) $period));
        }
        $totalMessages = DB::table('dna_contact_messages')->count();
        $messages = $query->orderByDesc('id')->paginate(20)->withQueryString();

        return response()->view('contact-inbox', compact('messages', 'totalMessages', 'search', 'period'))
            ->header('Cache-Control', 'no-store');
    }
}
