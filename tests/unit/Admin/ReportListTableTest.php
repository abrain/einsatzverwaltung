<?php

namespace abrain\Einsatzverwaltung\Admin;

use abrain\Einsatzverwaltung\Model\IncidentReport;
use abrain\Einsatzverwaltung\UnitTestCase;
use Brain\Monkey\Expectation\Exception\ExpectationArgsRequired;
use Mockery;
use function Brain\Monkey\Functions\expect;
use function Brain\Monkey\Functions\when;

/**
 * @covers \abrain\Einsatzverwaltung\Admin\ReportListTable
 */
class ReportListTableTest extends UnitTestCase
{
    public function testAddsHooks()
    {
        $reportListTable = new ReportListTable();
        expect('add_action')->once()->with('manage_einsatz_posts_custom_column', [$reportListTable, 'filterColumnContentEinsatz'], 10, 2);
        expect('add_action')->once()->with('quick_edit_custom_box', [$reportListTable, 'quickEditCustomBox'], 10, 3);
        expect('add_action')->once()->with('bulk_edit_custom_box', [$reportListTable, 'bulkEditCustomBox'], 10, 2);
        expect('add_action')->once()->with('add_inline_data', [$reportListTable, 'addInlineData'], 10, 2);
        expect('add_filter')->once()->with('manage_edit-einsatz_columns', [$reportListTable, 'filterColumnsEinsatz']);

        $this->assertIsCallable([$reportListTable, 'filterColumnContentEinsatz']);
        $this->assertIsCallable([$reportListTable, 'quickEditCustomBox']);
        $this->assertIsCallable([$reportListTable, 'bulkEditCustomBox']);
        $this->assertIsCallable([$reportListTable, 'addInlineData']);
        $this->assertIsCallable([$reportListTable, 'filterColumnsEinsatz']);

        $reportListTable->addHooks();
    }

    /**
     * @uses \abrain\Einsatzverwaltung\Types\Report::getSlug()
     * @throws ExpectationArgsRequired
     */
    public function testAddsInlineDataToReports()
    {
        $reportListTable = new ReportListTable();
        $post = Mockery::mock('\WP_Post');
        $post->ID = 1397;
        $postType = Mockery::mock('\WP_Post_Type');
        $postType->name = 'einsatz';

        expect('get_post_meta')->once()->with(1397, 'einsatz_incidentNumber', true)->andReturn('2024/625');
        $this->expectOutputString('<div id="report_number_1397" class="meta_input">2024/625</div>');
        $reportListTable->addInlineData($post, $postType);
    }

    /**
     * @uses \abrain\Einsatzverwaltung\Types\Report::getSlug()
     * @throws ExpectationArgsRequired
     */
    public function testAddsInlineDataToReportsIfEmpty()
    {
        $reportListTable = new ReportListTable();
        $post = Mockery::mock('\WP_Post');
        $post->ID = 243;
        $postType = Mockery::mock('\WP_Post_Type');
        $postType->name = 'einsatz';

        expect('get_post_meta')->once()->with(243, 'einsatz_incidentNumber', true)->andReturn('');
        $this->expectOutputString('<div id="report_number_243" class="meta_input"></div>');
        $reportListTable->addInlineData($post, $postType);
    }

    /**
     * @uses \abrain\Einsatzverwaltung\Types\Report::getSlug()
     * @throws ExpectationArgsRequired
     */
    public function testAddsInlineDataToReportsOnMetaError()
    {
        $reportListTable = new ReportListTable();
        $post = Mockery::mock('\WP_Post');
        $post->ID = 62523;
        $postType = Mockery::mock('\WP_Post_Type');
        $postType->name = 'einsatz';

        expect('get_post_meta')->once()->with(62523, 'einsatz_incidentNumber', true)->andReturn(false);
        $this->expectOutputString('<div id="report_number_62523" class="meta_input"></div>');
        $reportListTable->addInlineData($post, $postType);
    }

    /**
     * @uses \abrain\Einsatzverwaltung\Types\Report::getSlug()
     */
    public function testDoesNotAddInlineDataToOtherPostTypes()
    {
        $reportListTable = new ReportListTable();
        $post = Mockery::mock('\WP_Post');
        $postType = Mockery::mock('\WP_Post_Type');
        $postType->name = 'post';

        $this->expectOutputString('');
        expect('get_post_meta')->never();
        $reportListTable->addInlineData($post, $postType);
    }

    public function testPrintsColumnContentForSingleIncidentNumber()
    {
        $report = $this->createMock(IncidentReport::class);
        $report->method('getNumber')->willReturn('14782/132');
        $report->method('getWeight')->willReturn(1);

        $reportListTable = new ReportListTable();
        $this->assertEquals('14782/132', $reportListTable->getColumnContent('e_nummer', $report));
    }

    public function testPrintsColumnContentForMultipleIncidentNumbers()
    {
        $report = $this->createMock(IncidentReport::class);
        $report->method('getNumber')->willReturn('12893/001');
        $report->method('getWeight')->willReturn(3);

        $reportListTable = new ReportListTable();
        $this->assertEquals('12893/001<br>(3 incidents)', $reportListTable->getColumnContent('e_nummer', $report));
    }

    /**
     * @uses \abrain\Einsatzverwaltung\Types\Report::getSlug()
     */
    public function testPrintsColumnContentForTypeOfIncident()
    {
        $term = Mockery::mock('\WP_Term');
        $term->taxonomy = 'toi';
        $term->term_id = 234678;
        $term->name = 'term name raw';
        $term->slug = 'abc-2';

        $report = $this->createMock(IncidentReport::class);
        $report->method('getTypeOfIncident')->willReturn($term);
        $reportListTable = new ReportListTable();

        expect('add_query_arg')->once()->with(array('post_type' => 'einsatz', $term->taxonomy => $term->slug), 'edit.php')->andReturn('edit.php?post_type=einsatz&toi=abc-2');
        expect('sanitize_term_field')->once()->with('name', $term->name, $term->term_id, $term->taxonomy, 'display')->andReturn('term name clean');

        $this->assertEquals('<a href="edit.php?post_type=einsatz&toi=abc-2">term name clean</a>', $reportListTable->getColumnContent('e_art', $report));
    }

    public function testPrintsColumnContentForNoTypeOfIncident()
    {
        $report = $this->createMock(IncidentReport::class);

        $reportListTable = new ReportListTable();
        $report->method('getTypeOfIncident')->willReturn(null);
        $this->assertEquals('', $reportListTable->getColumnContent('e_art', $report));
    }
}
