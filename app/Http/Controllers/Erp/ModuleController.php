<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\Company;
use App\Models\Franchise;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class ModuleController extends Controller
{
    /**
     * Module key => [route slug, page title]
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const MODULES = [
        'mod1' => ['admin-business', '1. Admin & Business Management'],
        'mod2' => ['supplier-purchase', '2. Supplier & Purchase Management'],
        'mod3' => ['grn-liquid-stock', '3. Receiving (GRN) & Liquid Inventory'],
        'mod4' => ['freezer-freezing', '4. Freezer & Freezing Management (Stock Processing)'],
        'mod5' => ['frozen-warehouse', '5. Frozen Stock & Warehouse Management'],
        'mod6' => ['cart-field-sales', '6. Cart & Field Sales Management'],
        'mod7' => ['counter-pos', '7. Counter / Direct Sales (POS)'],
        'mod8' => ['franchise-partners', '8. Franchise & Business Partner Management'],
        'mod9' => ['accounts', '9. Accounts & Finance Management (Double-Entry)'],
        'mod10' => ['expense-cost', '10. Expense & Cost Management'],
        'mod11' => ['hr-employees', '11. HR & Employee Management'],
        'mod12' => ['recruitment-leads', '12. Recruitment & HR Lead Management'],
        'mod13' => ['salary-incentives', '13. Salary, Incentive & Payroll Management'],
        'mod14' => ['sales-targets-kpi', '14. Sales Target & Performance Management'],
        'mod15' => ['reports-bi', '15. Reporting & Business Intelligence (BI)'],
        'mod16' => ['audit-security', '16. Audit, Security & Approval Management'],
    ];

    public function dashboard(): View
    {
        return $this->render('mod1');
    }

    public function operatingCounts(): JsonResponse
    {
        return response()->json([
            'carts' => Cart::query()->count(),
            'active_carts' => Cart::query()->where('is_active', true)->where('status', 'active')->count(),
            'franchises' => Franchise::query()->count(),
            'active_franchises' => Franchise::query()->where('is_active', true)->count(),
        ]);
    }

    public function show(string $slug): View
    {
        $moduleKey = $this->keyFromSlug($slug);

        abort_unless($moduleKey !== null, 404);

        return $this->render($moduleKey);
    }

    protected function render(string $moduleKey): View
    {
        $company = Company::query()->where('is_active', true)->orderBy('id')->first();

        return view('erp.shell', [
            'activeModule' => $moduleKey,
            'pageTitle' => self::MODULES[$moduleKey][1],
            'modules' => self::MODULES,
            'company' => $company,
        ]);
    }

    protected function keyFromSlug(string $slug): ?string
    {
        foreach (self::MODULES as $key => [$moduleSlug]) {
            if ($moduleSlug === $slug) {
                return $key;
            }
        }

        return null;
    }
}
