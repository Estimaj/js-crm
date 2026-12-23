<?php

namespace Tests\Browser;

use Facebook\WebDriver\Exception\NoSuchElementException;
use Facebook\WebDriver\Remote\RemoteWebElement;
use Facebook\WebDriver\WebDriverBy;
use Laravel\Dusk\ElementResolver;

/**
 * Dusk resolves every selector as CSS. This one also takes an XPath, which is any
 * selector that starts with "//", so click(), waitFor(), assertSeeIn() and the rest
 * can find an element by its text. The XPath searches the whole page. Dusk keeps the
 * element prefix of a scoped browser (with(), elsewhere()) to CSS, so use CSS there.
 */
final class XPathElementResolver extends ElementResolver
{
    /**
     * @param  string  $selector
     * @return RemoteWebElement
     *
     * @throws NoSuchElementException
     */
    public function findOrFail($selector)
    {
        return self::isXPath($selector)
            ? $this->driver->findElement(WebDriverBy::xpath($selector))
            : parent::findOrFail($selector);
    }

    /**
     * @param  string  $selector
     * @return RemoteWebElement[]
     */
    public function all($selector)
    {
        return self::isXPath($selector)
            ? $this->driver->findElements(WebDriverBy::xpath($selector))
            : parent::all($selector);
    }

    private static function isXPath(string $selector): bool
    {
        return str_starts_with($selector, '//');
    }
}
