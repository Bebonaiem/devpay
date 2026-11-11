<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CannedReply;
use Illuminate\Http\Request;

class CannedReplyController extends Controller
{
    public function index()
    {
        $replies = CannedReply::query()->latest()->paginate(20);

        return view('admin.canned.index', compact('replies'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:5000'],
        ]);

        CannedReply::query()->create($data);

        return back()->with('status', __('Canned reply added.'));
    }

    public function destroy(CannedReply $cannedReply)
    {
        $cannedReply->delete();

        return back();
    }
}
