<?php
declare(strict_types=1);

namespace Crier\Block;

use Cake\Core\Configure;
use InvalidArgumentException;

/**
 * The block types, by name: from `Crier.blocks` or a given list.
 */
class BlockRegistry
{
    /**
     * @var array<string, class-string<\Crier\Block\BlockInterface>>
     */
    protected array $classes = [];

    /**
     * @var array<string, \Crier\Block\BlockInterface>
     */
    protected array $instances = [];

    /**
     * @param array<string, mixed>|null $classes Name => class; null reads `Crier.blocks`. Falsy entries are skipped.
     * @throws \InvalidArgumentException When a class is no block type
     */
    public function __construct(?array $classes = null)
    {
        $classes ??= (array)Configure::read('Crier.blocks', []);
        foreach ($classes as $name => $class) {
            if (!$class) {
                continue;
            }
            if (!is_string($class) || !is_subclass_of($class, BlockInterface::class)) {
                throw new InvalidArgumentException(sprintf(
                    'Block type `%s`: `%s` does not implement %s.',
                    $name,
                    is_string($class) ? $class : get_debug_type($class),
                    BlockInterface::class,
                ));
            }
            $this->classes[(string)$name] = $class;
        }
    }

    /**
     * @param string $type Block type
     * @return bool
     */
    public function has(string $type): bool
    {
        return isset($this->classes[$type]);
    }

    /**
     * @param string $type Block type
     * @return \Crier\Block\BlockInterface
     * @throws \InvalidArgumentException When the type is unknown
     */
    public function get(string $type): BlockInterface
    {
        if (!isset($this->classes[$type])) {
            throw new InvalidArgumentException(sprintf('Unknown block type `%s`.', $type));
        }

        if (!isset($this->instances[$type])) {
            $block = new $this->classes[$type]();
            if ($block instanceof ContainerBlockInterface) {
                $block->setRegistry($this);
            }
            $this->instances[$type] = $block;
        }

        return $this->instances[$type];
    }

    /**
     * The same block types without those that hold blocks themselves: the
     * types allowed inside a container.
     *
     * @return static
     */
    public function withoutContainers(): static
    {
        $registry = clone $this;
        $registry->instances = [];
        $registry->classes = array_filter(
            $this->classes,
            fn(string $class): bool => !is_subclass_of($class, ContainerBlockInterface::class),
        );

        return $registry;
    }

    /**
     * Names of all block types, in configured order.
     *
     * @return array<string>
     */
    public function types(): array
    {
        return array_keys($this->classes);
    }

    /**
     * All block types by name.
     *
     * @return array<string, \Crier\Block\BlockInterface>
     */
    public function all(): array
    {
        $all = [];
        foreach ($this->types() as $type) {
            $all[$type] = $this->get($type);
        }

        return $all;
    }
}
