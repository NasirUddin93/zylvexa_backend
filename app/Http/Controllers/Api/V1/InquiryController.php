<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreInquiryRequest;
use App\Http\Resources\InquiryResource;
use App\Models\Inquiry;
use App\Notifications\NewInquiryReceived;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class InquiryController extends Controller
{
    /**
     * Store a contact or quote submission forwarded by the website.
     */
    public function store(StoreInquiryRequest $request): JsonResponse
    {
        $data = $request->validated();

        $inquiry = Inquiry::create([
            ...collect($data)->except(['consent', 'meta'])->all(),
            'consented_at' => now(),
            'ip_hash' => Inquiry::hashIp($data['meta']['ip'] ?? null),
            'user_agent' => isset($data['meta']['user_agent']) ? Str::limit($data['meta']['user_agent'], 250, '') : null,
        ]);

        $recipients = config('inquiries.notify');
        if ($recipients !== []) {
            Notification::route('mail', $recipients)->notify(new NewInquiryReceived($inquiry));
        }

        return InquiryResource::make($inquiry)->response()->setStatusCode(201);
    }
}
