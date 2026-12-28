import { execSync } from 'child_process';
import fs from 'fs';
import path from 'path';
import { expect, test } from '@playwright/test';
import { loginAsUser } from './helpers/auth';
import { gotoPage } from './helpers/navigation';

interface SettingsTeamsFixtures {
    email: string;
    teamId: number;
    teamName: string;
}

function setupSettingsTeamsFixtures(): SettingsTeamsFixtures {
    const cacheFile = path.resolve('test-results', 'settings-teams-fixtures.json');

    if (fs.existsSync(cacheFile)) {
        try {
            const cached = JSON.parse(fs.readFileSync(cacheFile, 'utf-8'));

            if (cached?.email && cached?.teamId) {
                return cached;
            }
        } catch {
            // Fall through to recreate fixtures
        }
    }

    const raw = execSync(
        'php artisan tinker --execute="' +
            'echo Illuminate\\\\Support\\\\Facades\\\\DB::transaction(function () { ' +
            "    \\$email = 'e2e-settings@example.com'; " +
            "    \\$user = App\\\\Models\\\\User::where('email', \\$email)->first() " +
            "        ?? App\\\\Models\\\\User::factory()->create(['email' => \\$email, 'name' => 'E2E Settings User', 'password' => bcrypt('password')]); " +
            "    if (!\\$user->current_team_id) { " +
            "        \\$team = App\\\\Models\\\\Team::factory()->personal()->create(['name' => 'E2E Settings Team']); " +
            "        \\$team->members()->attach(\\$user, ['role' => App\\\\Enums\\\\TeamRole::Owner->value]); " +
            "        \\$user->switchTeam(\\$team); " +
            "    } else { " +
            "        \\$team = \\$user->currentTeam; " +
            "    } " +
            "    return json_encode([" +
            "        'email' => \\$user->email, " +
            "        'teamId' => \\$team->id, " +
            "        'teamName' => \\$team->name, " +
            "    ]); " +
            '});"',
        { encoding: 'utf-8', stdio: ['pipe', 'pipe', 'pipe'] },
    ).trim();

    const jsonLine = raw.split('\n').pop() ?? '{}';
    const fixtures: SettingsTeamsFixtures = JSON.parse(jsonLine);

    fs.mkdirSync(path.dirname(cacheFile), { recursive: true });
    fs.writeFileSync(cacheFile, JSON.stringify(fixtures, null, 2));

    return fixtures;
}

test.describe('Settings & Teams Management (E2E-004, E2E-005)', () => {
    let fixtures: SettingsTeamsFixtures;

    test.beforeAll(() => {
        fixtures = setupSettingsTeamsFixtures();
    });

    test('renders profile and appearance settings pages for authenticated user', async ({ page }) => {
        await loginAsUser(page, { email: fixtures.email, password: 'password' });

        await gotoPage(page, '/settings/profile');
        await expect(page.locator('#app')).toBeAttached();
        await expect(page.locator('input#email, input[name="email"]').first()).toBeVisible({
            timeout: 10000,
        });

        await gotoPage(page, '/settings/appearance');
        await expect(page.locator('#app')).toBeAttached();
    });

    test('renders teams list and team edit page', async ({ page }) => {
        await loginAsUser(page, { email: fixtures.email, password: 'password' });

        await gotoPage(page, '/settings/teams');
        await expect(page.getByText(fixtures.teamName).first()).toBeVisible({
            timeout: 10000,
        });

        await gotoPage(page, `/settings/teams/${fixtures.teamId}`);
        await expect(page.locator('#app')).toBeAttached();
        expect(page.url()).toContain(`/settings/teams/${fixtures.teamId}`);
    });
});
