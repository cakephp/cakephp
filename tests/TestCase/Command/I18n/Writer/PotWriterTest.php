<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright     Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link          https://cakephp.org CakePHP(tm) Project
 * @since         5.5.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Test\TestCase\Command\I18n\Writer;

use Cake\Command\I18n\MessageCatalog;
use Cake\Command\I18n\Writer\PotWriter;
use Cake\Console\ConsoleIo;
use Cake\Console\TestSuite\StubConsoleInput;
use Cake\Console\TestSuite\StubConsoleOutput;
use Cake\Core\Exception\CakeException;
use Cake\TestSuite\TestCase;
use Cake\Utility\Filesystem;

class PotWriterTest extends TestCase
{
    protected string $path;

    protected function setUp(): void
    {
        parent::setUp();
        $this->path = TMP . 'tests' . DS . 'pot_writer_test' . DS;
        new Filesystem()->deleteDir($this->path);
        new Filesystem()->mkdir($this->path);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        new Filesystem()->deleteDir($this->path);
    }

    protected function io(): ConsoleIo
    {
        return new ConsoleIo(new StubConsoleOutput(), new StubConsoleOutput(), new StubConsoleInput([]));
    }

    public function testWrite(): void
    {
        $catalog = new MessageCatalog();
        $catalog->add('default', "Say \"hi\"\n", file: ROOT . DS . 'templates' . DS . 'a.php', line: 3);
        $catalog->add('admin/users', 'One', 'Many', 'ctx', ROOT . DS . 'src' . DS . 'b.php', 5);

        new PotWriter($this->io())->write($catalog, ['output' => $this->path]);

        $default = (string)file_get_contents($this->path . 'default.pot');
        $this->assertStringContainsString(
            "#: ./templates/a.php:3\nmsgid \"Say \\\"hi\\\"\\n\"\nmsgstr \"\"\n",
            $default,
        );

        $admin = (string)file_get_contents($this->path . 'admin_users.pot');
        $expected = "#: ./src/b.php:5\nmsgctxt \"ctx\"\nmsgid \"One\"\nmsgid_plural \"Many\"\nmsgstr[0] \"\"\nmsgstr[1] \"\"\n";
        $this->assertStringContainsString($expected, $admin);
    }

    public function testWriteWithoutIo(): void
    {
        $this->expectException(CakeException::class);
        $this->expectExceptionMessage('requires console IO');

        new PotWriter()->write(new MessageCatalog(), ['output' => $this->path]);
    }

    public function testWriteMergeWithoutLocation(): void
    {
        $catalog = new MessageCatalog();
        $catalog->add('default', 'Hello', file: ROOT . DS . 'a.php', line: 1);
        $catalog->add('admin', 'Hello', file: ROOT . DS . 'b.php', line: 2);

        new PotWriter($this->io())->write($catalog, [
            'output' => $this->path,
            'merge' => true,
            'location' => false,
        ]);

        $this->assertFileDoesNotExist($this->path . 'admin.pot');
        $default = (string)file_get_contents($this->path . 'default.pot');
        $this->assertSame(1, substr_count($default, 'msgid "Hello"'));
        $this->assertStringNotContainsString('#: ', $default);
    }
}
