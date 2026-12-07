<?php

namespace App\Services;

use App\Mail\BrandMessageMail;
use App\Models\Brand;
use App\Models\Buyer;
use App\Models\BuyerInboxMessage;
use Illuminate\Support\Facades\Mail;

/** Sends a message to a buyer by mail (queued) and/or to their in-app inbox. */
class BuyerNotifier
{
    /**
     * @param  string[]  $mailExtra  extra paragraphs only for the e-mail
     */
    public function notify(
        Buyer $buyer,
        ?string $inboxType,
        string $title,
        string $body,
        ?string $link = null,
        array $mailExtra = [],
        ?string $actionText = null,
        bool $mail = true,
        bool $queueMail = true,
    ): void {
        if ($buyer->isAnonymized()) {
            return;
        }

        if ($inboxType) {
            BuyerInboxMessage::create([
                'buyer_id' => $buyer->id,
                'type' => $inboxType,
                'title' => $title,
                'body' => $body,
                'link' => $link,
            ]);
        }

        if ($mail) {
            $brand = Brand::find($buyer->brand_id);
            $url = $link ? rtrim(config('warrantyloop.frontend_url'), '/').$link : null;
            $message = new BrandMessageMail(
                $brand,
                $title,
                array_values(array_filter(array_merge([$body], $mailExtra))),
                $url ? ($actionText ?? 'Ver en la app') : null,
                $url,
            );
            // Inside a queued batch job the mail is sent right away (the job is already async).
            $queueMail ? Mail::to($buyer->email)->queue($message) : Mail::to($buyer->email)->send($message);
        }
    }
}
