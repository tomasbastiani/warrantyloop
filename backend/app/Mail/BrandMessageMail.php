<?php

namespace App\Mail;

use App\Models\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Generic branded e-mail: a title, a few paragraphs and an optional button.
 * Used for every transactional message of the app.
 */
class BrandMessageMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  string[]  $paragraphs
     */
    public function __construct(
        public Brand $brand,
        public string $title,
        public array $paragraphs,
        public ?string $actionText = null,
        public ?string $actionUrl = null,
        public ?string $highlight = null,
    ) {
    }

    public function build(): self
    {
        return $this->subject($this->title.' · '.$this->brand->name)
            ->view('mail.brand-message');
    }
}
