<?php

namespace Tests\Browser;

use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DuskTestCase;

class SignInScreenshotsTest extends DuskTestCase
{
    /**
     * @return array<string, array{string, int, int}>
     */
    public static function viewports(): array
    {
        return [
            'desktop' => ['sign-in-desktop', 1280, 800],
            'phone' => ['sign-in-phone', 390, 844],
        ];
    }

    #[DataProvider('viewports')]
    public function test_sign_in_page_is_screenshotted(string $name, int $width, int $height): void
    {
        $this->browse(function (Browser $browser) use ($name, $width, $height) {
            $browser->resize($width, $height)
                ->visit('/login')
                ->waitFor('form')
                ->screenshot($name);
        });

        $this->assertFileExists(static::artifactsDir().'/screenshots/'.$name.'.png');
    }
}
