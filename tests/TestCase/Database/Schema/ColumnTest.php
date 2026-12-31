<?php
declare(strict_types=1);

namespace Cake\Test\TestCase\Database\Schema;

use Cake\Database\Schema\Column;
use Cake\Database\Schema\PostgresSchemaDialect;
use Cake\Database\Schema\TableSchemaInterface;
use Cake\Database\TypeFactory;
use Cake\TestSuite\TestCase;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use TestApp\Database\Type\IntType;

class ColumnTest extends TestCase
{
    /**
     * Unserializing column data created by an older CakePHP version (where a
     * promoted property such as `fixed` or `spatialType` did not yet exist)
     * must not throw "must not be accessed before initialization".
     *
     * @link https://github.com/cakephp/cakephp/issues/19562
     */
    public function testUnserializeLegacyDataWithoutNewProperties(): void
    {
        $column = new Column('created', 'string');
        // Simulate a legacy serialized payload: remove properties added after
        // Column first shipped so they are absent from the serialized data.
        Closure::bind(function (): void {
            unset($this->fixed, $this->geometryType, $this->spatialType);
        }, $column, Column::class)();

        $restored = unserialize(serialize($column));

        $this->assertInstanceOf(Column::class, $restored);
        $this->assertNull($restored->getFixed());
        $this->assertNull($restored->getGeometryType());
        $this->assertNull($restored->getSpatialType());
        $result = $restored->toArray();
        $this->assertNull($result['fixed']);
        $this->assertArrayNotHasKey('spatialType', $result);
    }

    public function testSetName(): void
    {
        $column = new Column('body', 'string');
        $this->assertSame('body', $column->getName());

        $column->setName('id');
        $this->assertSame('id', $column->getName());
    }

    public function testSetType(): void
    {
        $column = new Column('body', 'string');
        $this->assertSame(TableSchemaInterface::TYPE_STRING, $column->getType());

        $column->setType('integer');
        $this->assertSame('integer', $column->getType());

        // Types are not validated, so that we can preserve types we don't have specific handling
        // for, as drivers and dialects can implement their own types.
        $column->setType('imaginary');
        $this->assertSame('imaginary', $column->getType());
    }

    public function testSetBaseTypeExplicit(): void
    {
        $column = new Column('body', 'string');
        $this->assertSame(TableSchemaInterface::TYPE_STRING, $column->getBaseType());

        $column
            ->setType('fancy-int')
            ->setBaseType('integer');
        $this->assertSame('fancy-int', $column->getType());
        $this->assertSame('integer', $column->getBaseType());
    }

    public function testGetBaseTypeInferredFromTypeFactory(): void
    {
        TypeFactory::map('int', IntType::class);
        $column = new Column('int_val', 'int');
        $this->assertSame(TableSchemaInterface::TYPE_INTEGER, $column->getBaseType());
        $this->assertSame('int', $column->getType());
    }

    public function testSetLength(): void
    {
        $column = new Column('body', 'string');
        $this->assertNull($column->getLength());

        $column->setLength(255);
        $this->assertSame(255, $column->getLength());
    }

    public function testSetNull(): void
    {
        $column = new Column('body', 'string');
        $this->assertFalse($column->isNull());
        $this->assertNull($column->getNull());

        $column->setNull(false);
        $this->assertFalse($column->isNull());
        $this->assertFalse($column->getNull());

        $column->setNull(true);
        $this->assertTrue($column->isNull());
        $this->assertTrue($column->getNull());
    }

    public function testSetDefault(): void
    {
        $column = new Column('body', 'string');
        $this->assertNull($column->getDefault());

        $column->setDefault('default_value');
        $this->assertSame('default_value', $column->getDefault());
    }

    public function testSetGenerated(): void
    {
        $column = new Column('body', 'integer');
        $this->assertNull($column->getGenerated());

        $column->setGenerated('by default');
        $this->assertSame('by default', $column->getGenerated());

        $column->setGenerated(PostgresSchemaDialect::GENERATED_BY_DEFAULT);
        $this->assertSame(PostgresSchemaDialect::GENERATED_BY_DEFAULT, $column->getGenerated());
    }

    public function testSetIdentity(): void
    {
        $column = new Column('body', 'string');
        $this->assertFalse($column->isIdentity());

        $column->setIdentity(true);
        $this->assertTrue($column->isIdentity());
        $this->assertTrue($column->getIdentity());

        $column->setIdentity(false);
        $this->assertFalse($column->isIdentity());
        $this->assertFalse($column->getIdentity());
    }

    public function testSetOnUpdate(): void
    {
        $column = new Column('body', 'string');
        $this->assertNull($column->getOnUpdate());

        $column->setOnUpdate('CURRENT_TIMESTAMP');
        $this->assertSame('CURRENT_TIMESTAMP', $column->getOnUpdate());
    }

    public function testSetAttributesThrowsExceptionIfOptionIsNotString(): void
    {
        $column = new Column('body', 'string');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('"0" is not a valid column option.');

        $column->setAttributes(['identity']);
    }

    public function testSetAfter(): void
    {
        $column = new Column('body', 'string');
        $this->assertNull($column->getAfter());

        $column->setAfter('previous_column');
        $this->assertSame('previous_column', $column->getAfter());
    }

    public function testSetComment(): void
    {
        $column = new Column('body', 'string');
        $this->assertNull($column->getComment());

        $column->setComment('This is a comment');
        $this->assertSame('This is a comment', $column->getComment());
    }

    public function testSetUnsigned(): void
    {
        $column = new Column('body', 'integer');
        $this->assertNull($column->getUnsigned());

        $column->setUnsigned(false);
        $this->assertFalse($column->getUnsigned());

        $column->setUnsigned(true);
        $this->assertTrue($column->getUnsigned());
        $this->assertTrue($column->isUnsigned());
        $this->assertFalse($column->isSigned());
    }

    public function testSetAttributesIdentity(): void
    {
        $column = new Column('body', 'string');
        $this->assertFalse($column->isNull());
        $this->assertFalse($column->isIdentity());

        $column->setAttributes(['identity' => true]);
        $this->assertFalse($column->isNull());
        $this->assertTrue($column->isIdentity());
    }

    public function testSetCollation(): void
    {
        $column = new Column('body', 'string');
        $this->assertNull($column->getCollate());

        $column->setCollate('utf8mb4_general_ci');
        $this->assertSame('utf8mb4_general_ci', $column->getCollate());
    }

    public function testSetSrid(): void
    {
        $column = new Column('body', 'string');
        $this->assertNull($column->getSrid());

        $column->setSrid(4326);
        $this->assertSame(4326, $column->getSrid());
    }

    public function testSetAttributes(): void
    {
        $column = new Column('body', 'string');
        $options = [
            'type' => 'string',
            'length' => 255,
            'null' => false,
            'default' => 'default_value',
            'charset' => 'utf8mb4',
            'collate' => 'utf8mb4_general_ci',
        ];
        $column->setAttributes($options);

        $this->assertSame(255, $column->getLength());
        $this->assertFalse($column->isNull());
        $this->assertSame('default_value', $column->getDefault());
        $this->assertSame('utf8mb4', $column->getCharset());
        $this->assertSame('utf8mb4_general_ci', $column->getCollate());
    }

    public static function toArrayDataProvider(): array
    {
        return [
            'datetime null' => ['datetime', null, 'datetime'],
            'datetime' => ['datetime', 0, 'datetime'],
            'datetimefractional' => ['datetime', 6, 'datetimefractional'],
            'timestamp null' => ['timestamp', null, 'timestamp'],
            'timestamp' => ['timestamp', 0, 'timestamp'],
            'timestampfractional' => ['timestamp', 6, 'timestampfractional'],
        ];
    }

    #[DataProvider('toArrayDataProvider')]
    public function testToArrayDatetimeToDatetimeFractional(string $inType, $precision, $outType): void
    {
        $column = new Column('created', $inType, precision: $precision);
        $result = $column->toArray();

        $this->assertSame($outType, $result['type']);
        $this->assertSame($precision, $result['precision']);
    }
}
