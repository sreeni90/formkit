<?php

namespace App\Mail;

use App\Models\Submission;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Tells a manager that a response arrived. The answers stay in the app. */
class FormResponseMail extends Mailable
{
    use Queueable;

    public function __construct(public Submission $submission) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'New response: '.$this->submission->form->title);
    }

    public function content(): Content
    {
        $form = $this->submission->form;

        return new Content(
            text: 'mail.form-response-text',
            with: [
                'formTitle' => $form->title,
                'receivedAt' => $this->submission->received_at,
                'receipt' => $this->submission->receipt,
                'url' => route('responses.show', ['ws' => $form->workspace->slug, 'submission' => $this->submission->id]),
            ],
        );
    }
}
