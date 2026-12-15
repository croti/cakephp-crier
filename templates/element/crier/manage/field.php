<?php
/**
 * One form field in Bootstrap markup, with BootstrapUI's FormHelper (as in
 * Cronyx apps) and with CakePHP's plain one.
 *
 *     echo $this->element('Crier.crier/manage/field', ['field' => 'title', 'options' => ['label' => 'Title']]);
 *
 * @var \Cake\View\View $this
 * @var string $field Field name
 * @var array<string, mixed> $options FormHelper::control() options
 */
use function Cake\Core\h;

$options ??= [];

if (str_starts_with(get_class($this->Form), 'BootstrapUI\\')) {
    echo $this->Form->control($field, $options);

    return;
}

$type = $options['type'] ?? null;
$checkbox = $type === 'checkbox';
$label = $options['label'] ?? null;
if (is_string($label)) {
    $options['label'] = ['text' => $label, 'class' => $checkbox ? 'form-check-label' : 'form-label'];
}
if (isset($options['help']) && is_string($options['help'])) {
    $options['templateVars']['help'] = '<div class="form-text">' . h($options['help']) . '</div>';
    unset($options['help']);
}
$options += [
    'class' => $checkbox ? 'form-check-input' : ($type === 'select' || isset($options['options']) ? 'form-select' : 'form-control'),
    'templates' => [
        'inputContainer' => $checkbox
            ? '<div class="form-check mb-3">{{content}}{{help}}</div>'
            : '<div class="mb-3">{{content}}{{help}}</div>',
        'inputContainerError' => '<div class="mb-3">{{content}}{{error}}{{help}}</div>',
        'error' => '<div class="invalid-feedback d-block">{{content}}</div>',
        'nestingLabel' => '{{hidden}}{{input}}<label{{attrs}}>{{text}}</label>',
    ],
];
$options['templateVars']['help'] ??= '';
if ($this->Form->isFieldError($field)) {
    $options['class'] .= ' is-invalid';
}
echo $this->Form->control($field, $options);
