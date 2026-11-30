<?php

declare(strict_types=1);

namespace SfKit\Tests;

use PHPUnit\Framework\TestCase;
use SfKit\Query\QueryBuilder;
use SfKit\Query\Raw;

final class QueryBuilderTest extends TestCase
{
    public function testBasicQuery(): void
    {
        $q = (new QueryBuilder(null, 'Account'))->select('Id', 'Name')->where('Industry', 'Tech')->where('AnnualRevenue', '>', 100)->orderBy('Name', 'desc')->limit(5);
        $this->assertSame("SELECT Id, Name FROM Account WHERE Industry = 'Tech' AND AnnualRevenue > 100 ORDER BY Name DESC LIMIT 5", $q->toSoql());
    }

    public function testEscapesInjection(): void
    {
        $q = (new QueryBuilder(null, 'Account'))->where('Name', "O'Brien' OR Name != '");
        $this->assertSame("SELECT Id FROM Account WHERE Name = 'O\\'Brien\\' OR Name != \\''", $q->toSoql());
    }

    public function testRejectsBadIdentifier(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new QueryBuilder(null, 'Account'))->where('Name = 1 OR Id', 'x');
    }

    public function testGroupedWhereInAndRaw(): void
    {
        $q = (new QueryBuilder(null, 'Opportunity'))
            ->where(fn ($w) => $w->where('Stage', 'Won')->orWhere('Stage', 'Open'))
            ->whereIn('Type', ['A', 'B'])
            ->where('CloseDate', '>=', Raw::of('LAST_N_DAYS:30'))
            ->whereNull('ParentId');
        $this->assertSame("SELECT Id FROM Opportunity WHERE (Stage = 'Won' OR Stage = 'Open') AND Type IN ('A', 'B') AND CloseDate >= LAST_N_DAYS:30 AND ParentId = null", $q->toSoql());
    }

    public function testChildSubquery(): void
    {
        $q = (new QueryBuilder(null, 'Account'))->select('Name')->withChildren('Contacts', fn ($c) => $c->select('Email'));
        $this->assertSame('SELECT Name, (SELECT Email FROM Contacts) FROM Account', $q->toSoql());
    }
}
