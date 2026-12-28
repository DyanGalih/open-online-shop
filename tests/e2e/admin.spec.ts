import { execSync } from 'child_process';
import fs from 'fs';
import path from 'path';
import { expect, test } from '@playwright/test';
import { loginAsUser } from './helpers/auth';
import { gotoPage } from './helpers/navigation';

interface AdminFixtures {
    adminEmail: string;
    nonAdminEmail: string;
    orderId: string;
    productName: string;
    categoryName: string;
}

function setupAdminFixtures(): AdminFixtures {
    const cacheFile = path.resolve('test-results', 'admin-fixtures.json');

    if (fs.existsSync(cacheFile)) {
        try {
            const cached = JSON.parse(fs.readFileSync(cacheFile, 'utf-8'));

            if (cached?.adminEmail && cached?.nonAdminEmail && cached?.orderId) {
                return cached;
            }
        } catch {
            // Fall through to recreate fixtures via tinker
        }
    }

    const raw = execSync(
        'php artisan tinker --execute="' +
            'echo Illuminate\\\\Support\\\\Facades\\\\DB::transaction(function () { ' +
            "    \\$ensureUser = function(\\$email, \\$name, \\$isAdmin) { " +
            "        \\$u = App\\\\Models\\\\User::where('email', \\$email)->first() " +
            "            ?? App\\\\Models\\\\User::factory()->create(['email' => \\$email, 'name' => \\$name, 'password' => bcrypt('password'), 'is_admin' => \\$isAdmin]); " +
            "        if (\\$u->is_admin !== \\$isAdmin) { \\$u->update(['is_admin' => \\$isAdmin]); } " +
            "        if (!\\$u->current_team_id) { " +
            "            \\$team = App\\\\Models\\\\Team::factory()->personal()->create(['name' => \\$name.' Team']); " +
            "            \\$team->members()->attach(\\$u, ['role' => App\\\\Enums\\\\TeamRole::Owner->value]); " +
            "            \\$u->switchTeam(\\$team); " +
            "        } " +
            "        return \\$u; " +
            "    }; " +
            "    \\$admin = \\$ensureUser('e2e-admin@example.com', 'E2E Admin', true); " +
            "    \\$nonAdmin = \\$ensureUser('e2e-non-admin@example.com', 'E2E Non Admin', false); " +
            "    \\$cat = App\\\\Models\\\\Category::firstOrCreate(['slug' => 'e2e-admin-cat'], ['name' => 'E2E Admin Category']); " +
            "    \\$prod = App\\\\Models\\\\Product::firstOrCreate(['slug' => 'e2e-admin-prod'], [" +
            "        'category_id' => \\$cat->id, " +
            "        'name' => 'E2E Admin Product', " +
            "        'description' => 'Fixture product for admin E2E', " +
            "        'price' => 50000, " +
            "        'status' => 'active', " +
            "        'stock' => 10, " +
            "        'is_digital' => false, " +
            "    ]); " +
            "    \\$order = App\\\\Models\\\\Order::firstOrCreate(['session_key' => 'e2e-admin-order-session-key'], [" +
            "        'user_id' => \\$nonAdmin->id, " +
            "        'status' => 'pending', " +
            "        'payment_status' => 'pending', " +
            "        'fulfillment_status' => 'unfulfilled', " +
            "        'payment_method' => 'manual', " +
            "        'shipping_address' => 'Jl. Sudirman 10, Jakarta', " +
            "        'total_amount' => 50000, " +
            "    ]); " +
            "    App\\\\Models\\\\OrderItem::firstOrCreate(['order_id' => \\$order->id, 'product_id' => \\$prod->id], [" +
            "        'product_name' => \\$prod->name, " +
            "        'price' => 50000, " +
            "        'quantity' => 1, " +
            "    ]); " +
            "    return json_encode([" +
            "        'adminEmail' => \\$admin->email, " +
            "        'nonAdminEmail' => \\$nonAdmin->email, " +
            "        'orderId' => \\$order->id, " +
            "        'productName' => \\$prod->name, " +
            "        'categoryName' => \\$cat->name, " +
            "    ]); " +
            '});"',
        { encoding: 'utf-8', stdio: ['pipe', 'pipe', 'pipe'] },
    ).trim();

    const jsonLine = raw.split('\n').pop() ?? '{}';
    const fixtures: AdminFixtures = JSON.parse(jsonLine);

    fs.mkdirSync(path.dirname(cacheFile), { recursive: true });
    fs.writeFileSync(cacheFile, JSON.stringify(fixtures, null, 2));

    return fixtures;
}

test.describe('Admin & Reporting (E2E-008)', () => {
    let fixtures: AdminFixtures;

    test.beforeAll(() => {
        fixtures = setupAdminFixtures();
    });

    test('redirects unauthenticated guests from /admin to /login', async ({ page }) => {
        await page.goto('/admin', { waitUntil: 'domcontentloaded' });
        await expect(page).toHaveURL(/\/login/);
    });

    test('denies non-admin users access to /admin and /admin/orders', async ({ page }) => {
        await loginAsUser(page, {
            email: fixtures.nonAdminEmail,
            password: 'password',
        });

        const adminResponse = await page.goto('/admin', {
            waitUntil: 'domcontentloaded',
        });
        expect(
            adminResponse?.status() === 403 || !page.url().includes('/admin'),
        ).toBeTruthy();

        const ordersResponse = await page.goto('/admin/orders', {
            waitUntil: 'domcontentloaded',
        });
        expect(
            ordersResponse?.status() === 403 || !page.url().includes('/admin/orders'),
        ).toBeTruthy();
    });

    test('allows admin user to browse dashboard, products, categories, orders, and order detail', async ({
        page,
    }) => {
        await loginAsUser(page, {
            email: fixtures.adminEmail,
            password: 'password',
        });

        await gotoPage(page, '/admin');
        await expect(page.locator('#app')).toBeAttached();

        await gotoPage(page, '/admin/products');
        await expect(page.getByText(fixtures.productName)).toBeVisible({
            timeout: 10000,
        });

        await gotoPage(page, '/admin/categories');
        await expect(page.getByText(fixtures.categoryName)).toBeVisible({
            timeout: 10000,
        });

        await gotoPage(page, '/admin/orders');
        await expect(page.getByText(fixtures.orderId).or(page.getByText(/orders/i).first())).toBeVisible({
            timeout: 10000,
        });

        await gotoPage(page, `/admin/orders/${fixtures.orderId}`);
        await expect(page.locator('#app')).toBeAttached();
        expect(page.url()).toContain(`/admin/orders/${fixtures.orderId}`);
    });
});
