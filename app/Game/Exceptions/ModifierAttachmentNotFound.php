<?php

namespace App\Game\Exceptions;

use App\Models\Submission;
use RuntimeException;

class ModifierAttachmentNotFound extends RuntimeException {
    public function __construct(
        public readonly Submission $submission,
        public readonly int $attachmentId,
    ) {
        parent::__construct(
            "Modifier attachment #{$attachmentId} was not found on submission #{$submission->id}.",
        );
    }
}
