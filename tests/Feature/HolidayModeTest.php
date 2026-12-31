<?php

namespace Tests\Feature;

use App\Enums\HolidayMode;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HolidayModeTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: HolidayMode, 1: string, 2: string|null}>
     */
    public static function seasonProvider(): array
    {
        return [
            'auto before the season' => [HolidayMode::Auto, '2026-11-30', null],
            'auto on december 1st' => [HolidayMode::Auto, '2026-12-01', 'winter'],
            'auto on december 30th' => [HolidayMode::Auto, '2026-12-30', 'winter'],
            'auto on new year\'s eve' => [HolidayMode::Auto, '2026-12-31', 'new_year'],
            'auto on epiphany' => [HolidayMode::Auto, '2027-01-06', 'new_year'],
            'auto after epiphany' => [HolidayMode::Auto, '2027-01-07', null],
            'forced on outside the season' => [HolidayMode::On, '2026-06-15', 'winter'],
            'forced on after epiphany' => [HolidayMode::On, '2027-01-07', 'winter'],
            'forced off during the season' => [HolidayMode::Off, '2026-12-31', null],
        ];
    }

    #[DataProvider('seasonProvider')]
    public function test_pages_share_the_holiday_theme_of_the_day(HolidayMode $mode, string $date, ?string $expected): void
    {
        Setting::put(HolidayMode::SETTING_KEY, $mode->value);
        $this->travelTo($date);

        $this->actingAs(User::factory()->create())
            ->get(route('home'))
            ->assertInertia(fn ($page) => $page->where('holiday_theme', $expected));
    }

    public function test_administrator_can_change_the_holiday_mode(): void
    {
        $admin = User::factory()->create(['is_administrator' => true]);

        $this->actingAs($admin)
            ->put(route('admin.holiday-mode.update'), ['mode' => 'off'])
            ->assertRedirect();

        $this->assertSame(HolidayMode::Off, HolidayMode::current());
    }

    public function test_holiday_mode_rejects_unknown_values(): void
    {
        $admin = User::factory()->create(['is_administrator' => true]);

        $this->actingAs($admin)
            ->put(route('admin.holiday-mode.update'), ['mode' => 'always'])
            ->assertSessionHasErrors('mode');

        $this->assertSame(HolidayMode::Auto, HolidayMode::current());
    }

    public function test_non_administrator_cannot_change_the_holiday_mode(): void
    {
        $this->actingAs(User::factory()->create())
            ->put(route('admin.holiday-mode.update'), ['mode' => 'on'])
            ->assertForbidden();

        $this->assertSame(HolidayMode::Auto, HolidayMode::current());
    }
}
