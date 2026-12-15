<?php
declare(strict_types=1);

namespace Crier\Block;

use Cake\Core\Configure;
use function Cake\Core\h;
use function Cake\I18n\__d;

/**
 * Source code, shown as is, with its language for syntax highlighting.
 */
class CodeBlock extends AbstractBlock
{
    /**
     * @inheritDoc
     */
    public function label(): string
    {
        return __d('crier', 'Code');
    }

    /**
     * @inheritDoc
     */
    public function icon(): string
    {
        return 'code-slash';
    }

    /**
     * @inheritDoc
     */
    public function fields(): array
    {
        $languages = Configure::read('Crier.code.languages');
        $languages = is_array($languages) && $languages !== [] ? $languages : ['plaintext' => 'Text'];

        return [
            'code' => [
                'type' => 'textarea',
                'label' => __d('crier', 'Code'),
                'required' => true,
                'maxLength' => 100000,
            ],
            'language' => [
                'type' => 'select',
                'label' => __d('crier', 'Language'),
                'options' => $languages,
                'default' => (string)array_key_first($languages),
                'required' => true,
            ],
        ];
    }

    /**
     * @inheritDoc
     */
    public function html(array $data): string
    {
        $language = (string)preg_replace('/[^a-z0-9+#-]/i', '', $this->string($data, 'language'));

        return sprintf(
            '<pre class="crier-code"><code%s>%s</code></pre>',
            $language !== '' ? ' class="language-' . $language . '"' : '',
            h($this->string($data, 'code')),
        );
    }

    /**
     * @inheritDoc
     */
    public function text(array $data): string
    {
        return $this->string($data, 'code');
    }
}
