import { execSync } from 'child_process';
import fs from 'fs';
import path from 'path';
import { expect, test } from '@playwright/test';
import { gotoPage } from './helpers/navigation';

interface StorefrontFixtures {
    categorySlug: string;
    categoryName: string;
    inStockName: string;
    outOfStockName: string;
}

function setupStorefrontFixtures(): StorefrontFixtures {
    const cacheFile = path.resolve('test-results', 'storefront-fixtures.json');

    if (fs.existsSync(cacheFile)) {
        try {
            const cached = JSON.parse(fs.readFileSync(cacheFile, 'utf-8'));

            if (cached?.categorySlug && cached?.inStockName) {
                return cached;
            }
        } catch {
            // Fall through to recreate fixtures
        }
    }

    const raw = execSync(
        'php artisan tinker --execute="' +
            'echo Illuminate\\\\Support\\\\Facades\\\\DB::transaction(function () { ' +
            "    \\$cat = App\\\\Models\\\\Category::firstOrCreate(['slug' => 'e2e-storefront-cat'], ['name' => 'E2E Storefront Cat']); " +
            "    \\$inStock = App\\\\Models\\\\Product::firstOrCreate(['slug' => 'e2e-storefront-instock'], [" +
            "        'category_id' => \\$cat->id, " +
            "        'name' => 'E2E Available Gadget', " +
            "        'description' => 'Available storefront product', " +
            "        'price' => 75000, " +
            "        'status' => 'active', " +
            "        'stock' => 12, " +
            "        'is_digital' => false, " +
            "    ]); " +
            "    \\$outOfStock = App\\\\Models\\\\Product::firstOrCreate(['slug' => 'e2e-storefront-oos'], [" +
            "        'category_id' => \\$cat->id, " +
            "        'name' => 'E2E Soldout Gadget', " +
            "        'description' => 'Out of stock storefront product', " +
            "        'price' => 85000, " +
            "        'status' => 'active', " +
            "        'stock' => 0, " +
            "        'is_digital' => false, " +
            "    ]); " +
            "    return json_encode([" +
            "        'categorySlug' => \\$cat->slug, " +
            "        'categoryName' => \\$cat->name, " +
            "        'inStockName' => \\$inStock->name, " +
            "        'outOfStockName' => \\$outOfStock->name, " +
            "    ]); " +
            '});"',
        { encoding: 'utf-8', stdio: ['pipe', 'pipe', 'pipe'] },
    ).trim();

    const jsonLine = raw.split('\n').pop() ?? '{}';
    const fixtures: StorefrontFixtures = JSON.parse(jsonLine);

    fs.mkdirSync(path.dirname(cacheFile), { recursive: true });
    fs.writeFileSync(cacheFile, JSON.stringify(fixtures, null, 2));

    return fixtures;
}

test.describe('Catalog & Storefront Content (E2E-006, E2E-009)', () => {
    let fixtures: StorefrontFixtures;

    test.beforeAll(() => {
        fixtures = setupStorefrontFixtures();
    });

    test('renders storefront home page without console errors', async ({ page }) => {
        const consoleErrors: string[] = [];
        page.on('console', (msg) => {
            if (msg.type() === 'error') {
                consoleErrors.push(msg.text());
            }
        });

        await gotoPage(page, '/');
        await expect(page.locator('#app')).toBeAttached();
        expect(consoleErrors).toEqual([]);
    });

    test('lists products on /catalog and supports category filter and search', async ({ page }) => {
        await gotoPage(page, '/catalog');
        await expect(page.getByText(fixtures.inStockName)).toBeVisible({ timeout: 10000 });

        await gotoPage(page, `/catalog?category=${encodeURIComponent(fixtures.categorySlug)}`);
        await expect(page.getByText(fixtures.inStockName)).toBeVisible({ timeout: 10000 });

        await gotoPage(page, '/catalog?search=E2E%20Available%20Gadget');
        await expect(page.getByText(fixtures.inStockName)).toBeVisible({ timeout: 10000 });
        await expect(page.getByText(fixtures.outOfStockName)).toHaveCount(0);
    });

    test('handles empty search state gracefully on /catalog', async ({ page }) => {
        await gotoPage(page, '/catalog?search=__nonexistent_e2e_product_xyz__');
        await expect(page.locator('#app')).toBeAttached();
        await expect(page.getByText(fixtures.inStockName)).toHaveCount(0);
    });

    test('renders catalog across mobile, tablet, and desktop viewports', async ({ page }) => {
        for (const viewport of [
            { width: 390, height: 844 },
            { width: 768, height: 1024 },
            { width: 1280, height: 800 },
        ]) {
            await page.setViewportSize(viewport);
            await gotoPage(page, '/catalog');
            await expect(page.locator('#app')).toBeAttached();
        }
    });
});
