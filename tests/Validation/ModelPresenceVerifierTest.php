<?php

use October\Rain\Validation\ModelPresenceVerifier;
use Illuminate\Validation\DatabasePresenceVerifierInterface;

/**
 * ModelPresenceVerifierTest
 */
class ModelPresenceVerifierTest extends TestCase
{
    /**
     * testConditionsOnlyApplyToModelTable confirms other tables are counted with the rule's own conditions
     */
    public function testConditionsOnlyApplyToModelTable()
    {
        $inner = new TestRecordingPresenceVerifier;
        $verifier = new ModelPresenceVerifier($inner, 'posts', ['draft_mode' => '1']);

        $verifier->getCount('posts', 'slug', 'live', null, null, ['site_id' => '2']);
        $verifier->getMultiCount('posts', 'id', [1, 2]);
        $verifier->getCount('categories', 'slug', 'news', null, null, ['site_id' => '2']);

        $this->assertEquals([
            ['site_id' => '2', 'draft_mode' => '1'],
            ['draft_mode' => '1'],
            ['site_id' => '2'],
        ], $inner->extras);
    }

    /**
     * testRuleConditionsComeFirst confirms a condition written in the rule is kept over the one of the model
     */
    public function testRuleConditionsComeFirst()
    {
        $inner = new TestRecordingPresenceVerifier;
        $verifier = new ModelPresenceVerifier($inner, 'posts', ['draft_mode' => '1']);

        $verifier->getCount('posts', 'slug', 'live', null, null, ['draft_mode' => '2']);

        $this->assertEquals([['draft_mode' => '2']], $inner->extras);
    }

    /**
     * testConnectionIsPassedOn confirms the connection reaches the verifier that counts the rows
     */
    public function testConnectionIsPassedOn()
    {
        $inner = new TestRecordingPresenceVerifier;
        $verifier = new ModelPresenceVerifier($inner, 'posts', []);

        $verifier->setConnection('other');

        $this->assertEquals('other', $inner->connection);
    }
}

/**
 * TestRecordingPresenceVerifier records the conditions of each count
 */
class TestRecordingPresenceVerifier implements DatabasePresenceVerifierInterface
{
    /**
     * @var array extras passed to each count
     */
    public $extras = [];

    /**
     * @var string|null connection
     */
    public $connection;

    /**
     * getCount
     */
    public function getCount($collection, $column, $value, $excludeId = null, $idColumn = null, array $extra = [])
    {
        $this->extras[] = $extra;
        return 0;
    }

    /**
     * getMultiCount
     */
    public function getMultiCount($collection, $column, array $values, array $extra = [])
    {
        $this->extras[] = $extra;
        return 0;
    }

    /**
     * setConnection
     */
    public function setConnection($connection)
    {
        $this->connection = $connection;
    }
}
