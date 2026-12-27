<?php

namespace App\Http\Controllers;

use App\Services\HimRegistrationReview;
use Illuminate\Http\Request;

final class HnRegistrationController extends Controller
{
    public function __construct(private HimRegistrationReview $reviews) {}

    public function index()
    {
        return response()->json(['records' => $this->reviews->all()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function decide(Request $request, string $id)
    {
        $data = $request->validate([
            'status' => 'required|in:review,more,approved,rejected',
            'version' => 'required|integer|min:1',
            'reason' => 'nullable|string|max:500',
            'hn' => 'nullable|string|max:32',
            'verified' => 'sometimes|boolean',
            'open_hn' => 'sometimes|boolean',
        ]);

        return response()->json($this->reviews->decide($id, $data));
    }
}
