<?php
declare(strict_types=1);

namespace Crier\Test\Fixture;

use Cake\TestSuite\Fixture\TestFixture;
use Cake\Utility\Inflector;

/**
 * Base of the Crier fixtures. A fixture reads its schema through a table
 * object whose alias it derives from the table name (crier_posts gives
 * CrierPosts). No such class exists, and a CakePHP 5 app turns off
 * fallback table classes when it boots; so the alias is pointed to the
 * plugin's real table class first.
 */
abstract class CrierFixture extends TestFixture
{
    /**
     * The plugin's table class of this fixture.
     *
     * @var class-string<\Cake\ORM\Table>
     */
    protected string $tableClass;

    /**
     * @return void
     */
    public function init(): void
    {
        $alias = Inflector::camelize($this->table);
        $locator = $this->getTableLocator();
        if (!$locator->exists($alias)) {
            $locator->setConfig($alias, ['className' => $this->tableClass, 'table' => $this->table]);
        }
        parent::init();
    }
}
