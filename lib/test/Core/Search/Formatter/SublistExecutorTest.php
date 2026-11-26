<?php

// (c) Copyright by authors of the Tiki Wiki CMS Groupware Project
//
// All Rights Reserved. See copyright.txt for details and a complete list of authors.
// Licensed under the GNU LESSER GENERAL PUBLIC LICENSE. See license.txt for details.

namespace Tiki\Lib\Test\Core\Search\Formatter;

use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Search\Formatter\Sublist\Executor;
use Search\Formatter\Sublist\Parser;
use Search\Formatter\Sublist\Record;
use Search_Formatter;
use Search_Formatter_Plugin_Interface;

class SublistExecutorTest extends TestCase
{
    public function testEmptyParentContentBecomesExactEmptyMatch()
    {
        $body = $this->rewrite(
            '{filter field="tracker_field_child" content="$parent.tracker_field_parent$"}',
            [['tracker_field_parent' => '']]
        );

        $this->assertStringContainsString('exact=""', $body);
        $this->assertStringNotContainsString('content=', $body);
    }

    public function testEmptyParentContentKeepsSingleQuotes()
    {
        $body = $this->rewrite(
            "{filter field=\"tracker_field_child\" content='\$parent.tracker_field_parent\$'}",
            [['tracker_field_parent' => '']]
        );

        $this->assertStringContainsString("exact=''", $body);
        $this->assertStringNotContainsString('content=', $body);
    }

    public function testEmptyExactParentReferenceStaysExact()
    {
        $body = $this->rewrite(
            '{filter field="tracker_field_child" exact="$parent.tracker_field_parent$"}',
            [['tracker_field_parent' => '']]
        );

        $this->assertStringContainsString('exact=""', $body);
        $this->assertStringNotContainsString('content=', $body);
    }

    public function testZeroParentContentStaysContentFilter()
    {
        $body = $this->rewrite(
            '{filter field="tracker_field_child" content="$parent.tracker_field_parent$"}',
            [['tracker_field_parent' => '0']]
        );

        $this->assertStringContainsString('content="0"', $body);
        $this->assertStringNotContainsString('exact=', $body);
    }

    public function testNonEmptyParentContentStaysContentFilter()
    {
        $body = $this->rewrite(
            '{filter field="tracker_field_child" content="$parent.tracker_field_parent$"}',
            [
                ['tracker_field_parent' => 'alpha'],
                ['tracker_field_parent' => 'beta'],
            ]
        );

        $this->assertStringContainsString('content="alpha OR beta"', $body);
        $this->assertStringNotContainsString('exact=', $body);
    }

    public function testRootFilterAppliesToEveryRowOfAMultipleParent()
    {
        $data = $this->assignNested(
            '{filter field="tracker_field_owner" exact="$root.object_id$"}'
            . '{filter field="tracker_field_parent" exact="$parent.object_id$"}'
        );

        $this->assertSame('child-a1', $data[0][0]['children']['object_id']);
        $this->assertSame('root-1', $data[0][0]['children']['tracker_field_owner']);
        $this->assertSame('child-b1', $data[0][1]['children']['object_id']);
        $this->assertSame('root-1', $data[0][1]['children']['tracker_field_owner']);
        $this->assertSame('child-a2', $data[1][0]['children']['object_id']);
        $this->assertSame('root-2', $data[1][0]['children']['tracker_field_owner']);
    }

    public function testAncestorFilterAppliesToEveryRowOfAMultipleParent()
    {
        $data = $this->assignNested(
            '{filter field="tracker_field_owner" exact="$parent.parent.object_id$"}'
            . '{filter field="tracker_field_parent" exact="$parent.object_id$"}'
        );

        $this->assertSame('child-b1', $data[0][1]['children']['object_id']);
        $this->assertSame('root-1', $data[0][1]['children']['tracker_field_owner']);
        $this->assertSame('child-a2', $data[1][0]['children']['object_id']);
    }

    public function testRootFilterOnASingleParentStaysOnThatRow()
    {
        $parser = new Parser();
        $parent = new Record('parents', $parser);
        $child = new Record('children', $parser);
        $parent->addSublist($child);
        $child->setBody('{filter field="tracker_field_owner" exact="$root.object_id$"}');

        $root = [
            ['object_id' => 'root-1'],
            ['object_id' => 'root-2'],
        ];
        $data = [
            ['object_id' => 'item-a'],
            ['object_id' => 'item-b'],
        ];
        $dataset = new ReflectionProperty(Record::class, 'dataset');
        $dataset->setValue($child, $data);

        $hits = [
            ['object_id' => 'child-1', 'tracker_field_owner' => 'root-1', 'tracker_field_parent' => 'item-a'],
            ['object_id' => 'child-2', 'tracker_field_owner' => 'root-2', 'tracker_field_parent' => 'item-b'],
            ['object_id' => 'child-other', 'tracker_field_owner' => 'root-9', 'tracker_field_parent' => 'item-a'],
        ];
        $this->assign($child, $data, $root, $hits);

        $this->assertSame('item-a', $data[0]['object_id']);
        $this->assertSame('child-1', $data[0]['children']['object_id']);
        $this->assertSame('item-b', $data[1]['object_id']);
        $this->assertSame('child-2', $data[1]['children']['object_id']);
    }

    private function assignNested(string $plugin): array
    {
        $parser = new Parser();
        $parent = new Record('parents', $parser);
        $parent->setMultiple(true);
        $child = new Record('children', $parser);
        $parent->addSublist($child);
        $child->setBody($plugin);

        $root = [
            ['object_id' => 'root-1'],
            ['object_id' => 'root-2'],
        ];
        $data = [
            [
                ['object_id' => 'item-a'],
                ['object_id' => 'item-b'],
            ],
            [
                ['object_id' => 'item-a'],
            ],
        ];
        $dataset = new ReflectionProperty(Record::class, 'dataset');
        $dataset->setValue($parent, $root);
        $dataset->setValue($child, $data);

        $hits = [
            ['object_id' => 'child-a1', 'tracker_field_owner' => 'root-1', 'tracker_field_parent' => 'item-a'],
            ['object_id' => 'child-b1', 'tracker_field_owner' => 'root-1', 'tracker_field_parent' => 'item-b'],
            ['object_id' => 'child-a2', 'tracker_field_owner' => 'root-2', 'tracker_field_parent' => 'item-a'],
            // Same parent row as child-b1, other root. Arrives last so a row matched only on its parent id keeps the wrong child.
            ['object_id' => 'child-b2', 'tracker_field_owner' => 'root-2', 'tracker_field_parent' => 'item-b'],
        ];
        $this->assign($child, $data, $root, $hits);

        return $data;
    }

    private function assign(Record $record, array &$data, array &$root, array $hits): void
    {
        $formatter = new Search_Formatter($this->createMock(Search_Formatter_Plugin_Interface::class));
        $executor = new class ($record, $formatter, $hits) extends Executor {
            private $hits;

            public function __construct(Record $record, Search_Formatter $formatter, array $hits)
            {
                parent::__construct($record, $formatter);
                $this->hits = $hits;
            }

            public function assign(array &$data, array &$root): void
            {
                $this->runOnDataset($data, $root);
            }

            protected function performSearch(string $body)
            {
                return $this->hits;
            }
        };

        $executor->assign($data, $root);
    }

    private function rewrite(string $plugin, array $dataset): string
    {
        $record = new Record('children', new Parser());
        $record->setBody($plugin);

        $datasetProperty = new ReflectionProperty(Record::class, 'dataset');
        $datasetProperty->setValue($record, $dataset);

        $formatter = new Search_Formatter($this->createMock(Search_Formatter_Plugin_Interface::class));
        $executor = new class ($record, $formatter) extends Executor {
            public function rewrittenBody(): string
            {
                return $this->replacePlaceholders();
            }
        };

        return $executor->rewrittenBody();
    }
}
