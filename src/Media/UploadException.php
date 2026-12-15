<?php
declare(strict_types=1);

namespace Crier\Media;

use RuntimeException;

/**
 * An upload that was refused; the message is for the person uploading.
 */
class UploadException extends RuntimeException
{
}
