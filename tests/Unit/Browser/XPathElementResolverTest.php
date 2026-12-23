<?php

namespace Tests\Unit\Browser;

use Facebook\WebDriver\Remote\RemoteWebDriver;
use Facebook\WebDriver\Remote\RemoteWebElement;
use Facebook\WebDriver\WebDriverBy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Browser\XPathElementResolver;

class XPathElementResolverTest extends TestCase
{
    /**
     * @return array<string, array{string, WebDriverBy}>
     */
    public static function selectors(): array
    {
        return [
            'an XPath is searched as XPath' => ['//button[contains(., "Guardar")]', WebDriverBy::xpath('//button[contains(., "Guardar")]')],
            'anything else is CSS under body' => ['[role="dialog"]', WebDriverBy::cssSelector('body [role="dialog"]')],
        ];
    }

    #[DataProvider('selectors')]
    public function test_one_element_is_found_by_the_right_kind_of_selector(string $selector, WebDriverBy $expected): void
    {
        $element = $this->createStub(RemoteWebElement::class);
        $driver = $this->createMock(RemoteWebDriver::class);
        $driver->expects($this->once())->method('findElement')->with($expected)->willReturn($element);

        $this->assertSame($element, (new XPathElementResolver($driver))->findOrFail($selector));
    }

    #[DataProvider('selectors')]
    public function test_every_element_is_found_by_the_right_kind_of_selector(string $selector, WebDriverBy $expected): void
    {
        $elements = [$this->createStub(RemoteWebElement::class)];
        $driver = $this->createMock(RemoteWebDriver::class);
        $driver->expects($this->once())->method('findElements')->with($expected)->willReturn($elements);

        $this->assertSame($elements, (new XPathElementResolver($driver))->all($selector));
    }
}
