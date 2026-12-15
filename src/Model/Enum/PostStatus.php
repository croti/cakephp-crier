<?php
declare(strict_types=1);

namespace Crier\Model\Enum;

use Cake\Database\Type\EnumLabelInterface;
use function Cake\I18n\__d;

/**
 * Stored status of a post. Whether a published post is visible yet depends
 * on its date: see `Post::state()`.
 */
enum PostStatus: string implements EnumLabelInterface
{
    case Draft = 'draft';
    case Published = 'published';

    /**
     * @return string
     */
    public function label(): string
    {
        return match ($this) {
            self::Draft => __d('crier', 'Draft'),
            self::Published => __d('crier', 'Published'),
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
