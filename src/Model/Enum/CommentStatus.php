<?php
declare(strict_types=1);

namespace Crier\Model\Enum;

use Cake\Database\Type\EnumLabelInterface;
use function Cake\I18n\__d;

/**
 * Status of a comment: only approved comments are shown.
 */
enum CommentStatus: string implements EnumLabelInterface
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Spam = 'spam';

    /**
     * @return string
     */
    public function label(): string
    {
        return match ($this) {
            self::Pending => __d('crier', 'Waiting'),
            self::Approved => __d('crier', 'Approved'),
            self::Spam => __d('crier', 'Spam'),
        };
    }

    /**
     * Value ⇒ label, for select boxes.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
