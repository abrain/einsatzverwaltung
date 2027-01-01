<?php
namespace abrain\Einsatzverwaltung;

use Brain\Monkey;
use Brain\Monkey\Expectation\EscapeHelper;
use DateTime;
use DateTimeZone;
use Exception;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;
use function Brain\Monkey\Functions\when;
use function gmdate;

/**
 * Base class for unit testing, takes care of mocking many WordPress functions
 * @package abrain\Einsatzverwaltung
 */
class UnitTestCase extends TestCase
{
    use MockeryPHPUnitIntegration;

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        Monkey\Functions\stubTranslationFunctions();
        Monkey\Functions\stubEscapeFunctions();

        // Workaround: The esc_url stub prefixes relative URLs with http://, while WordPress does not
        when('esc_url')->alias(static function ($url) {
            if (preg_match('~^([/#?]|[a-z0-9-]+\.php)~i', $url)) {
                return str_replace(['&amp;', "'"], ['&#038;', '&#039;'], $url);
            }
            return EscapeHelper::escUrl($url);
        });

        Monkey\Functions\when('shortcode_atts')->alias(function ($defaults, $attributes) {
            $attributes = (array) $attributes;
            $result = [];
            foreach ($defaults as $name => $default) {
                if (array_key_exists($name, $attributes)) {
                    $result[$name] = $attributes[$name];
                } else {
                    $result[$name] = $default;
                }
            }
            return $result;
        });

        when('get_date_from_gmt')->alias(function ($string, $format = 'Y-m-d H:i:s') {
            try {
                $datetime = new DateTime($string, new DateTimeZone('UTC'));
            } catch (Exception $exception) {
                return gmdate($format, 0);
            }

            return $datetime->setTimezone(new DateTimeZone('Europe/Berlin'))->format($format);
        });

        when('sanitize_textarea_field')->returnArg();
        when('sanitize_text_field')->returnArg();
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Copied from WP_UnitTestCase
     *
     * @param array $expected
     * @param array $actual
     */
    protected function assertEqualSets(array $expected, array $actual)
    {
        sort($expected);
        sort($actual);
        $this->assertEquals($expected, $actual);
    }
}
