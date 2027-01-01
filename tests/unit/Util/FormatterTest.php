<?php
namespace abrain\Einsatzverwaltung\Util;

use abrain\Einsatzverwaltung\Frontend\AnnotationIconBar;
use abrain\Einsatzverwaltung\Model\IncidentReport;
use abrain\Einsatzverwaltung\Options;
use abrain\Einsatzverwaltung\PermalinkController;
use abrain\Einsatzverwaltung\ReportNumberController;
use abrain\Einsatzverwaltung\UnitTestCase;
use Brain\Monkey\Expectation\Exception\ExpectationArgsRequired;
use DateTime;
use Mockery;
use Throwable;
use WP_Term;
use function array_key_exists;
use function array_merge;
use function Brain\Monkey\Functions\expect;
use function Brain\Monkey\Functions\when;
use function date;

/**
 * Class FormatterTest
 * @covers \abrain\Einsatzverwaltung\Util\Formatter
 * @uses \abrain\Einsatzverwaltung\ReportNumberController::isAutoIncidentNumbers
 * @uses \abrain\Einsatzverwaltung\Types\AlertingMethod
 * @uses \abrain\Einsatzverwaltung\Types\CustomTaxonomy
 * @uses \abrain\Einsatzverwaltung\Types\Unit
 * @package abrain\Einsatzverwaltung\Util
 */
class FormatterTest extends UnitTestCase
{
    const POST_ID = 42;

    public function testGetDurationString()
    {
        $this->assertEquals('0 minutes', Formatter::getDurationString(0));
        $this->assertEquals('1 minute', Formatter::getDurationString(1));
        $this->assertEquals('59 minutes', Formatter::getDurationString(59));
        $this->assertEquals('1 hour', Formatter::getDurationString(60));
        $this->assertEquals('1 hour 1 minute', Formatter::getDurationString(61));
        $this->assertEquals('2 hours 2 minutes', Formatter::getDurationString(122));

        $this->assertEquals('0 min', Formatter::getDurationString(0, true));
        $this->assertEquals('1 min', Formatter::getDurationString(1, true));
        $this->assertEquals('59 min', Formatter::getDurationString(59, true));
        $this->assertEquals('1 h', Formatter::getDurationString(60, true));
        $this->assertEquals('1 h 1 min', Formatter::getDurationString(61, true));
        $this->assertEquals('2 h 2 min', Formatter::getDurationString(122, true));

        $this->assertEquals('', Formatter::getDurationString(-1));
        $this->assertEquals('9 minutes', Formatter::getDurationString('9'));
    }

    /**
     * @throws ExpectationArgsRequired
     * @uses \abrain\Einsatzverwaltung\ReportNumberController::isAutoIncidentNumbers
     */
    public function testReturnsNumberRangeForMultiIncidentReport()
    {
        $options = $this->createStub(Options::class);
        $permalinkController = $this->createStub(PermalinkController::class);
        $annotationIconBar = $this->createMock(AnnotationIconBar::class);
        $reportNumberController = $this->createMock(ReportNumberController::class);
        $formatter = new Formatter($options, $permalinkController, $annotationIconBar, $reportNumberController);

        $report = $this->createMock(IncidentReport::class);
        $report->method('getTimeOfAlerting')->willReturn(DateTime::createFromFormat('Y-m-d', '2019-03-15'));
        $report->method('getSequentialNumber')->willReturn('41');
        $report->method('getWeight')->willReturn(3);

        expect('get_option')->once()->with('einsatzverwaltung_incidentnumbers_auto', '0')->andReturn('1');

        $reportNumberController->expects($this->once())->method('formatNumberRange')->with(2019, 41, 3)->willReturn('2019/41 – 43');
        $this->assertEquals('2019/41 – 43', $formatter->getReportNumberRange($report));
    }

    /**
     * @throws ExpectationArgsRequired
     */
    public function testReturnsSimpleNumberForSingleReport()
    {
        $options = $this->createStub(Options::class);
        $permalinkController = $this->createStub(PermalinkController::class);
        $annotationIconBar = $this->createMock(AnnotationIconBar::class);
        $reportNumberController = $this->createMock(ReportNumberController::class);
        $formatter = new Formatter($options, $permalinkController, $annotationIconBar, $reportNumberController);

        $report = $this->createMock(IncidentReport::class);
        $report->method('getWeight')->willReturn(1);
        $report->method('getNumber')->willReturn('2020/185');

        $reportNumberController->expects($this->never())->method('formatNumberRange');
        $this->assertEquals('2020/185', $formatter->getReportNumberRange($report));
    }

    /**
     * @throws ExpectationArgsRequired
     * @uses \abrain\Einsatzverwaltung\ReportNumberController::isAutoIncidentNumbers
     */
    public function testReturnsSimpleNumberForManualNumbers()
    {
        $options = $this->createStub(Options::class);
        $permalinkController = $this->createStub(PermalinkController::class);
        $annotationIconBar = $this->createMock(AnnotationIconBar::class);
        $reportNumberController = $this->createMock(ReportNumberController::class);
        $formatter = new Formatter($options, $permalinkController, $annotationIconBar, $reportNumberController);

        $report = $this->createMock(IncidentReport::class);
        $report->method('getNumber')->willReturn('2017/062');

        expect('get_option')->once()->with('einsatzverwaltung_incidentnumbers_auto', '0')->andReturn('0');

        $reportNumberController->expects($this->never())->method('formatNumberRange');
        $this->assertEquals('2017/062', $formatter->getReportNumberRange($report));
    }

    public function testLeavesPatternWithoutTagsUnchanged()
    {
        $this->stubFunctionsForAllTags();
        $formatter = $this->createFormatter();

        $this->assertSame('Just 100% text', $formatter->formatIncidentData('Just 100% text', array(), $this->createReport()));
    }

    public function testReplacesAllOccurrencesOfMultipleTags()
    {
        $this->stubFunctionsForAllTags();
        $report = $this->createReport(array('getLocation' => 'Musterstadt', 'getNumber' => '2024/017'));

        $this->assertSame(
            '2024/017: Musterstadt (2024/017)',
            $this->createFormatter()->formatIncidentData('%number%: %location% (%number%)', array(), $report)
        );
    }

    public function testReplacesOnlyAllowedTags()
    {
        $report = $this->createReport(array('getLocation' => 'Musterstadt', 'getNumber' => '2024/017'));

        $this->assertSame(
            '2024/017: %location%',
            $this->createFormatter()->formatIncidentData('%number%: %location%', array('%number%'), $report)
        );
    }

    public function testDoesNotReplaceUnknownTags()
    {
        $this->assertSame(
            '%unknown%',
            $this->createFormatter()->formatIncidentData('%unknown%', array('%unknown%'), $this->createReport())
        );
    }

    public function testDoesNotReplaceContentTagEvenIfAllowed()
    {
        $this->stubFunctionsForAllTags();
        $formatter = $this->createFormatter();
        $report = $this->createReport();

        $this->assertSame('%content%', $formatter->formatIncidentData('%content%', array(), $report));
        $this->assertSame('%content%', $formatter->formatIncidentData('%content%', array('%content%'), $report));
    }

    public function testDoesNotReplaceReportSpecificTagsWithoutReport()
    {
        $this->stubFunctionsForAllTags();
        $pattern = '%title% %date% %time% %endTime% %duration% %incidentCommander% %incidentType% ' .
            '%incidentTypeHierarchical% %incidentTypeColor% %url% %location% %number% %numberRange% %seqNum% ' .
            '%annotations% %vehicles% %vehiclesByUnit% %additionalForces% %typesOfAlerting% %featuredImage% ' .
            '%featuredImageThumbnail% %workforce% %units%';

        $this->assertSame($pattern, $this->createFormatter()->formatIncidentData($pattern));
    }

    public function testReplacesFeedUrlWithoutReport()
    {
        expect('get_post_type_archive_feed_link')->once()->with('einsatz')->andReturn('https://example.org/feed');

        $this->assertSame('https://example.org/feed', $this->createFormatter()->formatIncidentData('%feedUrl%', array('%feedUrl%')));
    }

    public function testLinksToYearArchiveOfReport()
    {
        $permalinkController = $this->createMock(PermalinkController::class);
        $permalinkController->expects($this->once())->method('getYearArchiveLink')->with('2019')->willReturn('https://example.org/2019');
        $report = $this->createReport(array('getTimeOfAlerting' => new DateTime('2019-03-15 17:42:00')));

        $this->assertSame(
            'https://example.org/2019',
            $this->createFormatter(array(), null, $permalinkController)->formatIncidentData('%yearArchive%', array('%yearArchive%'), $report)
        );
    }

    public function testLinksToYearArchiveOfCurrentYearWithoutReport()
    {
        $permalinkController = $this->createMock(PermalinkController::class);
        $permalinkController->expects($this->once())->method('getYearArchiveLink')->with(date('Y'))->willReturn('https://example.org/current');

        $this->assertSame(
            'https://example.org/current',
            $this->createFormatter(array(), null, $permalinkController)->formatIncidentData('%yearArchive%', array('%yearArchive%'))
        );
    }

    /**
     * @dataProvider dataForPlainValues
     * @testdox Replaces $tag with the plain value from the report
     */
    public function testReplacesTagWithPlainValueFromReport(string $tag, string $getter, string $value)
    {
        $report = $this->createReport(array($getter => $value));

        $this->assertSame("[$value]", $this->createFormatter()->formatIncidentData("[$tag]", array($tag), $report));
    }

    /**
     * @return array
     */
    public function dataForPlainValues(): array
    {
        return array(
            'incident commander' => array('%incidentCommander%', 'getIncidentCommander', 'Erika Mustermann'),
            'location' => array('%location%', 'getLocation', 'Musterstadt'),
            'number' => array('%number%', 'getNumber', '2024/017'),
            'sequential number' => array('%seqNum%', 'getSequentialNumber', '17'),
            'workforce' => array('%workforce%', 'getWorkforce', '1/8'),
        );
    }

    public function testReplacesTitle()
    {
        expect('get_the_title')->once()->with(self::POST_ID)->andReturn('Zimmerbrand');

        $this->assertSame('Zimmerbrand', $this->createFormatter()->formatIncidentData('%title%', array('%title%'), $this->createReport()));
    }

    public function testUsesPlaceholderForMissingTitle()
    {
        expect('get_the_title')->once()->with(self::POST_ID)->andReturn('');

        $this->assertSame('(kein Titel)', $this->createFormatter()->formatIncidentData('%title%', array('%title%'), $this->createReport()));
    }

    public function testReplacesUrlWithPermalinkOfReport()
    {
        expect('get_permalink')->once()->with(self::POST_ID)->andReturn('https://example.org/report');

        $this->assertSame(
            'https://example.org/report',
            $this->createFormatter()->formatIncidentData('%url%', array('%url%'), $this->createReport())
        );
    }

    public function testFormatsDateAndTimeOfAlertingAccordingToSettings()
    {
        when('date_i18n')->alias('gmdate');
        $formatter = $this->createFormatter(array('date_format' => 'Y/m/d', 'time_format' => 'H.i'));
        $report = $this->createReport(array('getTimeOfAlerting' => new DateTime('2019-03-15 17:42:00')));

        $this->assertSame('2019/03/15 at 17.42', $formatter->formatIncidentData('%date% at %time%', array('%date%', '%time%'), $report));
    }

    public function testFormatsEndTimeAccordingToSettings()
    {
        when('date_i18n')->alias('gmdate');
        $formatter = $this->createFormatter(array('date_format' => 'Y/m/d', 'time_format' => 'H.i'));
        $report = $this->createReport(array('getTimeOfEnding' => '2019-03-16 01:05'));

        $this->assertSame('2019/03/16 01.05', $formatter->formatIncidentData('%endTime%', array('%endTime%'), $report));
    }

    public function testRemovesEndTimeTagIfEndTimeIsNotSet()
    {
        $report = $this->createReport(array('getTimeOfEnding' => ''));

        $this->assertSame('[]', $this->createFormatter()->formatIncidentData('[%endTime%]', array('%endTime%'), $report));
    }

    public function testReplacesDurationWithReadableString()
    {
        $report = $this->createReport(array('getDuration' => 122));

        $this->assertSame('2 hours 2 minutes', $this->createFormatter()->formatIncidentData('%duration%', array('%duration%'), $report));
    }

    public function testShowsIncidentTypeWithoutParents()
    {
        $report = $this->createReport(array('getTypeOfIncident' => $this->createTerm(12, 'Zimmerbrand', 11)));

        $this->assertSame('Zimmerbrand', $this->createFormatter()->formatIncidentData('%incidentType%', array('%incidentType%'), $report));
    }

    public function testShowsIncidentTypeWithParents()
    {
        expect('get_term')->once()->with(11, 'einsatzart')->andReturn($this->createTerm(11, 'Brand'));
        $report = $this->createReport(array('getTypeOfIncident' => $this->createTerm(12, 'Zimmerbrand', 11)));

        $this->assertSame(
            'Brand &gt; Zimmerbrand',
            $this->createFormatter()->formatIncidentData('%incidentTypeHierarchical%', array('%incidentTypeHierarchical%'), $report)
        );
    }

    public function testRemovesIncidentTypeTagsIfTypeIsNotSet()
    {
        $this->assertSame(
            '[][]',
            $this->createFormatter()->formatIncidentData('[%incidentType%][%incidentTypeHierarchical%]', array('%incidentType%', '%incidentTypeHierarchical%'), $this->createReport())
        );
    }

    public function testLinksIncidentTypeToArchiveOnlyInPostContext()
    {
        when('get_term_link')->justReturn('https://example.org/type');
        $formatter = $this->createFormatter(array('einsatzvw_show_einsatzart_archive' => '1'));
        $report = $this->createReport(array('getTypeOfIncident' => $this->createTerm(12, 'Zimmerbrand')));

        $inPost = $formatter->formatIncidentData('%incidentType%', array('%incidentType%'), $report, 'post');
        $this->assertStringStartsWith('Zimmerbrand&nbsp;<a href="https://example.org/type"', $inPost);
        $this->assertSame('Zimmerbrand', $formatter->formatIncidentData('%incidentType%', array('%incidentType%'), $report, 'widget'));
    }

    public function testReplacesIncidentTypeColor()
    {
        $this->stubTermMeta(array(12 => array('typecolor' => '#ff0000')));
        $report = $this->createReport(array('getTypeOfIncident' => $this->createTerm(12, 'Zimmerbrand')));

        $this->assertSame('#ff0000', $this->createFormatter()->formatIncidentData('%incidentTypeColor%', array('%incidentTypeColor%'), $report));
    }

    public function testInheritsColorIfIncidentTypeIsNotSet()
    {
        $this->assertSame(
            'inherit',
            $this->createFormatter()->formatIncidentData('%incidentTypeColor%', array('%incidentTypeColor%'), $this->createReport())
        );
    }

    public function testInheritsColorIfIncidentTypeHasNoColor()
    {
        $this->stubTermMeta(array());
        $report = $this->createReport(array('getTypeOfIncident' => $this->createTerm(12, 'Zimmerbrand')));

        $this->assertSame('inherit', $this->createFormatter()->formatIncidentData('%incidentTypeColor%', array('%incidentTypeColor%'), $report));
    }

    public function testShowsNumberRangeForReportWithMultipleIncidents()
    {
        $reportNumberController = $this->createMock(ReportNumberController::class);
        $reportNumberController->expects($this->once())->method('formatNumberRange')->with(2019, 41, 3)->willReturn('2019/41 – 43');
        $formatter = $this->createFormatter(array('einsatzverwaltung_incidentnumbers_auto' => '1'), null, null, null, $reportNumberController);
        $report = $this->createReport(array(
            'getTimeOfAlerting' => new DateTime('2019-03-15 17:42:00'),
            'getSequentialNumber' => '41',
            'getWeight' => 3
        ));

        $this->assertSame('2019/41 – 43', $formatter->formatIncidentData('%numberRange%', array('%numberRange%'), $report));
    }

    public function testShowsSimpleNumberInsteadOfRangeForSingleIncident()
    {
        $formatter = $this->createFormatter(array('einsatzverwaltung_incidentnumbers_auto' => '1'));
        $report = $this->createReport(array('getNumber' => '2019/41'));

        $this->assertSame('2019/41', $formatter->formatIncidentData('%numberRange%', array('%numberRange%'), $report));
    }

    public function testShowsSimpleNumberInsteadOfRangeForManualNumbers()
    {
        $formatter = $this->createFormatter(array('einsatzverwaltung_incidentnumbers_auto' => '0'));
        $report = $this->createReport(array('getNumber' => '2019/41', 'getWeight' => 3));

        $this->assertSame('2019/41', $formatter->formatIncidentData('%numberRange%', array('%numberRange%'), $report));
    }

    public function testShowsRangeOfSequentialNumbersForReportWithMultipleIncidents()
    {
        $report = $this->createReport(array('getSequentialNumber' => '41', 'getWeight' => 3));

        $this->assertSame('41&nbsp;- 43', $this->createFormatter()->formatIncidentData('%seqNum%', array('%seqNum%'), $report));
    }

    public function testReplacesAnnotationsWithIcons()
    {
        $annotationIconBar = $this->createMock(AnnotationIconBar::class);
        $annotationIconBar->expects($this->once())->method('render')->with(self::POST_ID)->willReturn('<i></i>');

        $this->assertSame(
            '<i></i>',
            $this->createFormatter(array(), null, null, $annotationIconBar)->formatIncidentData('%annotations%', array('%annotations%'), $this->createReport())
        );
    }

    public function testLinksVehiclesInPostContext()
    {
        $this->stubTermMeta(array(
            21 => array('vehicle_exturl' => 'https://example.org/lf10'),
            22 => array('fahrzeugpid' => '815')
        ));
        when('get_permalink')->alias(function ($postId) {
            return "https://example.org/?p=$postId";
        });
        $report = $this->createReport(array('getVehicles' => array(
            $this->createTerm(21, 'LF 10'),
            $this->createTerm(22, 'DLK 23'),
            $this->createTerm(23, 'MTW')
        )));

        $this->assertSame(
            '<a href="https://example.org/lf10" title="Mehr Informationen zu LF 10">LF 10</a>, ' .
            '<a href="https://example.org/?p=815" title="Mehr Informationen zu DLK 23">DLK 23</a>, MTW',
            $this->createFormatter()->formatIncidentData('%vehicles%', array('%vehicles%'), $report)
        );
    }

    public function testAddsArchiveLinkToVehiclesIfEnabled()
    {
        $this->stubTermMeta(array());
        when('get_term_link')->justReturn('https://example.org/vehicle');
        $options = $this->createStub(Options::class);
        $options->method('isShowFahrzeugArchive')->willReturn(true);
        $report = $this->createReport(array('getVehicles' => array($this->createTerm(21, 'LF 10'))));

        $this->assertStringStartsWith(
            'LF 10&nbsp;<a href="https://example.org/vehicle"',
            $this->createFormatter(array(), $options)->formatIncidentData('%vehicles%', array('%vehicles%'), $report)
        );
    }

    public function testGroupsVehiclesByUnit()
    {
        $this->stubTermMeta(array());
        $units = array(31 => $this->createTerm(31, 'Abteilung Nord'), 32 => $this->createTerm(32, 'Abteilung Süd'));
        when('get_term')->alias(function ($termId) use ($units) {
            return $units[$termId];
        });
        $report = $this->createReport(array('getVehiclesByUnit' => array(
            31 => array($this->createTerm(21, 'LF 10'), $this->createTerm(22, 'DLK 23')),
            32 => array(),
            -1 => array($this->createTerm(23, 'MTW'))
        )));

        $this->assertSame(
            '<ul><li><b>Abteilung Nord:</b> LF 10, DLK 23</li><li><b>Abteilung Süd</b></li><li>MTW</li></ul>',
            $this->createFormatter()->formatIncidentData('%vehiclesByUnit%', array('%vehiclesByUnit%'), $report)
        );
    }

    public function testLinksAdditionalForcesInPostContext()
    {
        $this->stubTermMeta(array(41 => array('url' => 'https://example.org/police')));
        $report = $this->createReport(array('getAdditionalForces' => array(
            $this->createTerm(41, 'Polizei'),
            $this->createTerm(42, 'Rettungsdienst')
        )));

        $this->assertSame(
            '<a href="https://example.org/police" title="Mehr Informationen zu Polizei" target="_self">Polizei</a>, Rettungsdienst',
            $this->createFormatter()->formatIncidentData('%additionalForces%', array('%additionalForces%'), $report)
        );
    }

    public function testLinksTypesOfAlertingInPostContext()
    {
        $this->stubTermMeta(array(51 => array('alertingmethod_exturl' => 'https://example.org/pager')));
        $report = $this->createReport(array('getTypesOfAlerting' => array(
            $this->createTerm(51, 'Funkmelder'),
            $this->createTerm(52, 'Sirene')
        )));

        $this->assertSame(
            '<a href="https://example.org/pager" title="Mehr Informationen über die Alarmierungsart Funkmelder">Funkmelder</a>, Sirene',
            $this->createFormatter()->formatIncidentData('%typesOfAlerting%', array('%typesOfAlerting%'), $report)
        );
    }

    public function testLinksUnitsInPostContext()
    {
        $this->stubTermMeta(array(31 => array('unit_exturl' => 'https://example.org/north')));
        $report = $this->createReport(array('getUnits' => array(
            $this->createTerm(31, 'Abteilung Nord'),
            $this->createTerm(32, 'Abteilung Süd')
        )));

        $this->assertSame(
            '<a href="https://example.org/north" title="Mehr Informationen zu Abteilung Nord">Abteilung Nord</a>, Abteilung Süd',
            $this->createFormatter()->formatIncidentData('%units%', array('%units%'), $report)
        );
    }

    /**
     * @dataProvider dataForTermLists
     * @testdox Shows only names for $tag outside of post context
     */
    public function testShowsOnlyNamesOfTermsOutsideOfPostContext(string $tag, string $getter, string $urlKey)
    {
        // Provide a URL to make sure that it is ignored on purpose
        $this->stubTermMeta(array(61 => array($urlKey => 'https://example.org/info')));
        $options = $this->createStub(Options::class);
        $options->method('isShowFahrzeugArchive')->willReturn(true);
        $options->method('isShowExtEinsatzmittelArchive')->willReturn(true);
        $report = $this->createReport(array($getter => array($this->createTerm(61, 'First'), $this->createTerm(62, 'Second'))));

        $this->assertSame(
            'First, Second',
            $this->createFormatter(array(), $options)->formatIncidentData($tag, array($tag), $report, 'widget')
        );
    }

    /**
     * @return array
     */
    public function dataForTermLists(): array
    {
        return array(
            'vehicles' => array('%vehicles%', 'getVehicles', 'vehicle_exturl'),
            'additional forces' => array('%additionalForces%', 'getAdditionalForces', 'url'),
            'types of alerting' => array('%typesOfAlerting%', 'getTypesOfAlerting', 'alertingmethod_exturl'),
            'units' => array('%units%', 'getUnits', 'unit_exturl'),
        );
    }

    public function testRemovesTagsOfEmptyTermLists()
    {
        $this->assertSame(
            '[][][][][]',
            $this->createFormatter()->formatIncidentData(
                '[%vehicles%][%vehiclesByUnit%][%additionalForces%][%typesOfAlerting%][%units%]',
                array('%vehicles%', '%vehiclesByUnit%', '%additionalForces%', '%typesOfAlerting%', '%units%'),
                $this->createReport()
            )
        );
    }

    public function testReplacesFeaturedImage()
    {
        expect('current_theme_supports')->once()->with('post-thumbnails')->andReturn(true);
        expect('get_the_post_thumbnail')->once()->with(self::POST_ID)->andReturn('<img src="full.jpg">');

        $this->assertSame(
            '<img src="full.jpg">',
            $this->createFormatter()->formatIncidentData('%featuredImage%', array('%featuredImage%'), $this->createReport())
        );
    }

    public function testRemovesFeaturedImageTagIfThemeDoesNotSupportThumbnails()
    {
        expect('current_theme_supports')->once()->with('post-thumbnails')->andReturn(false);
        expect('get_the_post_thumbnail')->never();

        $this->assertSame(
            '[]',
            $this->createFormatter()->formatIncidentData('[%featuredImage%]', array('%featuredImage%'), $this->createReport())
        );
    }

    public function testReplacesFeaturedImageThumbnail()
    {
        expect('has_post_thumbnail')->once()->with(self::POST_ID)->andReturn(true);
        expect('get_the_post_thumbnail')->once()->with(self::POST_ID, 'thumbnail')->andReturn('<img src="thumb.jpg">');

        $this->assertSame(
            '<img src="thumb.jpg">',
            $this->createFormatter()->formatIncidentData('%featuredImageThumbnail%', array('%featuredImageThumbnail%'), $this->createReport())
        );
    }

    public function testRemovesFeaturedImageThumbnailTagIfReportHasNoThumbnail()
    {
        expect('has_post_thumbnail')->once()->with(self::POST_ID)->andReturn(false);
        expect('get_the_post_thumbnail')->never();

        $this->assertSame(
            '[]',
            $this->createFormatter()->formatIncidentData('[%featuredImageThumbnail%]', array('%featuredImageThumbnail%'), $this->createReport())
        );
    }

    /**
     * @param array $wpOptions Values for get_option(), indexed by option name
     * @param Options|null $options
     * @param PermalinkController|null $permalinkController
     * @param AnnotationIconBar|null $annotationIconBar
     * @param ReportNumberController|null $reportNumberController
     *
     * @return Formatter
     */
    private function createFormatter(
        array $wpOptions = array(),
        ?Options $options = null,
        ?PermalinkController $permalinkController = null,
        ?AnnotationIconBar $annotationIconBar = null,
        ?ReportNumberController $reportNumberController = null
    ): Formatter {
        when('get_option')->alias(function ($name, $default = false) use ($wpOptions) {
            return array_key_exists($name, $wpOptions) ? $wpOptions[$name] : $default;
        });

        return new Formatter(
            $options ?? $this->createStub(Options::class),
            $permalinkController ?? $this->createStub(PermalinkController::class),
            $annotationIconBar ?? $this->createStub(AnnotationIconBar::class),
            $reportNumberController ?? $this->createStub(ReportNumberController::class)
        );
    }

    /**
     * @param array $values Return values, indexed by the name of the getter
     *
     * @return IncidentReport
     */
    private function createReport(array $values = array()): IncidentReport
    {
        $defaults = array(
            'getPostId' => self::POST_ID,
            'getTimeOfAlerting' => new DateTime('2024-02-03 04:05:00'),
            'getDuration' => false,
            'getWeight' => 1
        );

        $report = $this->createStub(IncidentReport::class);
        foreach (array_merge($defaults, $values) as $getter => $value) {
            $report->method($getter)->willReturn($value);
        }
        return $report;
    }

    /**
     * @param int $termId
     * @param string $name
     * @param int $parent
     *
     * @return WP_Term
     * @throws Throwable
     */
    private function createTerm(int $termId, string $name, int $parent = 0): WP_Term
    {
        $term = Mockery::mock('\WP_Term');
        $term->term_id = $termId;
        $term->name = $name;
        $term->parent = $parent;
        return $term;
    }

    /**
     * @param array $termMeta Arrays of meta values, indexed by term ID
     */
    private function stubTermMeta(array $termMeta)
    {
        when('get_term_meta')->alias(function ($termId, $key) use ($termMeta) {
            return $termMeta[$termId][$key] ?? '';
        });
    }

    /**
     * If the allowed tags are not restricted, the values of all tags may be determined, even if they are not used in
     * the pattern.
     */
    private function stubFunctionsForAllTags()
    {
        when('current_theme_supports')->justReturn(false);
        when('date_i18n')->alias('gmdate');
        when('get_permalink')->justReturn('');
        when('get_post_type_archive_feed_link')->justReturn('');
        when('get_the_title')->justReturn('');
        when('has_post_thumbnail')->justReturn(false);
    }
}
