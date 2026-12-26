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
namespace Cake\Test\TestCase\Command\I18n\Extractor;

use Cake\Command\I18n\Extractor\EnumLabelAttributeExtractor;
use Cake\Command\I18n\MessageCatalog;
use Cake\TestSuite\TestCase;

class EnumLabelAttributeExtractorTest extends TestCase
{
    public function testExtract(): void
    {
        $file = TEST_APP . 'TestApp' . DS . 'Model' . DS . 'Enum' . DS . 'ArticleDomainStatus.php';
        $catalog = new MessageCatalog();
        $extractor = new EnumLabelAttributeExtractor();
        $this->assertSame(['*.php'], $extractor->getFilePatterns());
        $extractor->extract($file, (string)file_get_contents($file), $catalog);

        $messages = $catalog->getMessages('news');
        $this->assertCount(2, $messages);
        $this->assertSame('Article is published in the news domain', $messages[0]->getMsgid());
        $this->assertSame('Article', $messages[0]->getContext());
        $this->assertSame([$file => [0]], $messages[0]->getReferences());
        $this->assertNull($messages[1]->getContext());
    }

    public function testExtractNonEnum(): void
    {
        $catalog = new MessageCatalog();
        new EnumLabelAttributeExtractor()->extract(
            '/app/a.php',
            "<?php\nnamespace Cake\\Command\\I18n;\nclass MessageCatalog {}\n",
            $catalog,
        );
        new EnumLabelAttributeExtractor()->extract('/app/b.php', "<?php\necho 1;\n", $catalog);

        $this->assertSame([], $catalog->getMessages());
        $this->assertSame([], $catalog->getWarnings());
    }

    public function testExtractUnloadableClass(): void
    {
        $catalog = new MessageCatalog();
        $code = "<?php\nnamespace Missing;\nenum DoesNotExist {}\n";
        new EnumLabelAttributeExtractor()->extract('/app/a.php', $code, $catalog);

        $this->assertSame([], $catalog->getMessages());
        $this->assertCount(1, $catalog->getWarnings());
        $this->assertStringContainsString(
            'Could not reflect class/enum Missing\DoesNotExist',
            $catalog->getWarnings()[0],
        );
    }
}
