import { execSync } from 'child_process';
import fs from 'fs';
import path from 'path';
import { expect, test } from '@playwright/test';
import { loginAsUser } from './helpers/auth';
import { gotoPage } from './helpers/navigation';

interface DashboardFixtures {
    email: string;
    primaryTeamSlug: string;
    secondaryTeamSlug: string;
    secondaryTeamName: string;
}

function setupDashboardFixtures(): DashboardFixtures {
    const cacheFile = path.resolve('test-results', 'dashboard-fixtures.json');

    if (fs.existsSync(cacheFile)) {
        try {
            const cached = JSON.parse(fs.readFileSync(cacheFile, 'utf-8'));

            if (cached?.email && cached?.primaryTeamSlug && cached?.secondaryTeamSlug) {
                return cached;
            }
        } catch {
            // Fall through to recreate fixtures
        }
    }

    const raw = execSync(
        'php artisan tinker --execute="' +
            'echo Illuminate\\\\Support\\\\Facades\\\\DB::transaction(function () { ' +
            "    \\$email = 'e2e-dashboard@example.com'; " +
            "    \\$user = App\\\\Models\\\\User::where('email', \\$email)->first() " +
            "        ?? App\\\\Models\\\\User::factory()->create(['email' => \\$email, 'name' => 'E2E Dashboard', 'password' => bcrypt('password')]); " +
            "    if (!\\$user->current_team_id) { " +
            "        \\$primary = App\\\\Models\\\\Team::factory()->personal()->create(['name' => 'E2E Primary Team']); " +
            "        \\$primary->members()->attach(\\$user, ['role' => App\\\\Enums\\\\TeamRole::Owner->value]); " +
            "        \\$user->switchTeam(\\$primary); " +
            "    } else { " +
            "        \\$primary = \\$user->currentTeam; " +
            "    } " +
            "    \\$secondary = App\\\\Models\\\\Team::where('slug', 'e2e-secondary-team')->first(); " +
            "    if (!\\$secondary) { " +
            "        \\$secondary = App\\\\Models\\\\Team::factory()->create(['name' => 'E2E Secondary Team', 'slug' => 'e2e-secondary-team', 'is_personal' => false]); " +
            "        \\$secondary->members()->attach(\\$user, ['role' => App\\\\Enums\\\\TeamRole::Owner->value]); " +
            "    } " +
            "    return json_encode([" +
            "        'email' => \\$user->email, " +
            "        'primaryTeamSlug' => \\$primary->slug, " +
            "        'secondaryTeamSlug' => \\$secondary->slug, " +
            "        'secondaryTeamName' => \\$secondary->name, " +
            "    ]); " +
            '});"',
        { encoding: 'utf-8', stdio: ['pipe', 'pipe', 'pipe'] },
    ).trim();

    const jsonLine = raw.split('\n').pop() ?? '{}';
    const fixtures: DashboardFixtures = JSON.parse(jsonLine);

    fs.mkdirSync(path.dirname(cacheFile), { recursive: true });
    fs.writeFileSync(cacheFile, JSON.stringify(fixtures, null, 2));

    return fixtures;
}

test.describe('Dashboard & Team Context (E2E-010)', () => {
    let fixtures: DashboardFixtures;

    test.beforeAll(() => {
        fixtures = setupDashboardFixtures();
    });

    test('redirects /dashboard to current team dashboard without console errors', async ({ page }) => {
        const consoleErrors: string[] = [];
        page.on('console', (msg) => {
            if (msg.type() === 'error') {
                consoleErrors.push(msg.text());
            }
        });

        await loginAsUser(page, { email: fixtures.email, password: 'password' });

        await page.goto('/dashboard', { waitUntil: 'domcontentloaded' });
        await expect(page).toHaveURL(/\/[^/]+\/dashboard/);
        await expect(page.locator('#app')).toBeAttached();
        expect(consoleErrors).toEqual([]);
    });

    test('renders secondary team dashboard directly when user is a member', async ({ page }) => {
        await loginAsUser(page, { email: fixtures.email, password: 'password' });

        await gotoPage(page, `/${fixtures.secondaryTeamSlug}/dashboard`);
        expect(page.url()).toContain(`/${fixtures.secondaryTeamSlug}/dashboard`);
        await expect(page.locator('#app')).toBeAttached();
    });
});
