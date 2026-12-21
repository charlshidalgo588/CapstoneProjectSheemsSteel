<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerSetting;
use App\Models\SalesItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CustomerController extends Controller
{
    /**
     * GET /api/customers?search=juan
     *
     * Feeds the POS customer name box.
     * - No search text: repeat buyers only.
     * - With search: every matching tracked customer,
     *   with repeat buyers prioritized.
     */
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));

        // Retrieve the current rule from the database.
        $minPurchases = CustomerSetting::repeatMinPurchases();

        $customers = Customer::query()
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($q) use ($search) {
                    $q->where('CustomerName', 'like', "%{$search}%")
                      ->orWhere('ContactNumber', 'like', "%{$search}%");
                });
            })
            ->withCount('sales as visits')
            ->get()
            ->map(fn ($c) => $this->withStatus($c, $minPurchases));

        if ($search === '') {
            $customers = $customers->filter(fn ($c) => $c->is_repeat);
        }

        return response()->json(
            $customers
                ->sortBy([
                    ['is_repeat', 'desc'],
                    ['visits', 'desc'],
                    ['CustomerName', 'asc']
                ])
                ->values()
                ->take(10)
        );
    }

    /**
     * GET /api/customers/list
     *
     * Every tracked customer with purchase statistics.
     * Powers the Customers page.
     */
    public function list()
    {
        // Get the saved repeat buyer threshold.
        $minPurchases = CustomerSetting::repeatMinPurchases();

        $rows = DB::table('customers')
            ->leftJoin(
                'sales',
                'sales.CustomerID',
                '=',
                'customers.CustomerID'
            )
            ->groupBy(
                'customers.CustomerID',
                'customers.CustomerCode',
                'customers.CustomerName',
                'customers.ContactNumber',
                'customers.IsRepeatBuyer'
            )
            ->selectRaw('
                customers.CustomerID,
                customers.CustomerCode,
                customers.CustomerName,
                customers.ContactNumber,
                customers.IsRepeatBuyer,
                COUNT(sales.SaleID) as visits,
                COALESCE(SUM(sales.TotalAmount), 0) as total_spent,
                MIN(sales.SaleDate) as first_purchase,
                MAX(sales.SaleDate) as last_purchase
            ')
            ->get()
            ->map(fn ($r) => $this->withStatus($r, $minPurchases))
            ->sortBy([
                ['visits', 'desc'],
                ['CustomerName', 'asc']
            ])
            ->values();

        return response()->json([
            'min_visits' => $minPurchases,
            'customers'  => $rows,
        ]);
    }

    /**
     * POST /api/customers
     *
     * Add a repeat buyer.
     *
     * - Existing repeat buyer: rejected.
     * - Existing tracked customer: upgraded.
     * - New customer: registered as a repeat buyer immediately.
     */
    public function store(Request $request)
    {
        $name = $this->cleanName(
            (string) $request->input('CustomerName')
        );

        $existing = $name !== ''
            ? $this->findByName($name)
            : null;

        $data = $this->validated(
            $request,
            $existing?->CustomerID
        );

        if ($existing) {

            $visits = DB::table('sales')
                ->where('CustomerID', $existing->CustomerID)
                ->count();

            // Use the database-backed threshold.
            $minPurchases = CustomerSetting::repeatMinPurchases();

            $alreadyRepeat = (bool) $existing->IsRepeatBuyer
                || $visits >= $minPurchases;

            if ($alreadyRepeat) {
                throw ValidationException::withMessages([
                    'CustomerName' =>
                        "“{$existing->CustomerName}” is already a repeat buyer ({$existing->CustomerCode}). No duplicate was added.",
                ]);
            }

            // Upgrade the existing tracked customer.
            $existing->IsRepeatBuyer = true;

            if (!empty($data['ContactNumber'])) {
                $existing->ContactNumber = $data['ContactNumber'];
            }

            $existing->save();

            return response()->json(
                array_merge(
                    $existing->toArray(),
                    ['upgraded' => true]
                )
            );
        }

        // Create a new repeat buyer.
        $customer = new Customer($data);

        $customer->IsRepeatBuyer = true;
        $customer->save();

        return response()->json($customer, 201);
    }

    /**
     * PUT /api/customers/{id}
     *
     * Edit customer name and phone number.
     */
    public function update(Request $request, $id)
    {
        $customer = Customer::findOrFail($id);

        $data = $this->validated(
            $request,
            (int) $customer->CustomerID
        );

        // Check duplicate names only when the name changes.
        if (
            mb_strtolower($data['CustomerName']) !==
            mb_strtolower(
                $this->cleanName(
                    (string) $customer->CustomerName
                )
            )
        ) {
            $other = $this->findByName(
                $data['CustomerName'],
                (int) $customer->CustomerID
            );

            if ($other) {
                throw ValidationException::withMessages([
                    'CustomerName' =>
                        "Another customer is already named “{$other->CustomerName}” ({$other->CustomerCode}).",
                ]);
            }
        }

        $customer->update($data);

        return response()->json($customer);
    }

    /**
     * DELETE /api/customers/{id}
     *
     * Delete a tracked customer.
     * Past sales are preserved.
     */
    public function destroy($id)
    {
        Customer::findOrFail($id)->delete();

        return response()->json([
            'message' => 'Customer deleted.'
        ]);
    }

    /**
     * GET /api/customers/{id}
     *
     * Retrieve one customer and their complete purchase history.
     */
    public function show($id)
    {
        $customer = Customer::findOrFail($id);

        $sales = DB::table('sales')
            ->where('CustomerID', $customer->CustomerID)
            ->orderByDesc('SaleDate')
            ->get([
                'SaleID',
                'SaleDate',
                'TotalAmount',
                'DiscountAmount',
                'PaymentMethod'
            ]);

        $itemsTable = (new SalesItem)->getTable();

        $itemsBySale = DB::table($itemsTable)
            ->join(
                'products',
                "{$itemsTable}.ProductID",
                '=',
                'products.ProductID'
            )
            ->whereIn(
                "{$itemsTable}.SaleID",
                $sales->pluck('SaleID')
            )
            ->select(
                "{$itemsTable}.SaleID",
                'products.ProductName',
                'products.Unit',
                "{$itemsTable}.Quantity",
                "{$itemsTable}.PriceAtSale"
            )
            ->get()
            ->groupBy('SaleID');

        $sales = $sales->map(function ($sale) use ($itemsBySale) {
            $sale->items = $itemsBySale
                ->get($sale->SaleID, collect())
                ->values();

            return $sale;
        });

        return response()->json([
            'customer' => $customer,
            'sales'    => $sales,
        ]);
    }

    /* =====================================================
       HELPER METHODS
    ===================================================== */

    /**
     * Clean customer names.
     *
     * Removes leading/trailing spaces and collapses
     * repeated spaces into one.
     */
    private function cleanName(string $name): string
    {
        return trim(
            preg_replace('/\s+/', ' ', $name)
        );
    }

    /**
     * Find a customer by name, ignoring capitalization.
     *
     * Optionally exclude a customer ID during editing.
     */
    private function findByName(
        string $name,
        ?int $exceptId = null
    ): ?Customer {
        return Customer::query()
            ->whereRaw(
                'LOWER(TRIM(CustomerName)) = ?',
                [mb_strtolower($this->cleanName($name))]
            )
            ->when(
                $exceptId,
                fn ($q) => $q->where(
                    'CustomerID',
                    '!=',
                    $exceptId
                )
            )
            ->first();
    }

    /**
     * Determine customer repeat buyer status.
     *
     * A customer qualifies when:
     * 1. They were manually added to the repeat buyer list.
     * 2. They reached the configured purchase threshold.
     *
     * Works with Eloquent models and query builder rows.
     */
    private function withStatus($row, int $minPurchases)
    {
        $listed = (bool) ($row->IsRepeatBuyer ?? false);

        $visits = (int) ($row->visits ?? 0);

        $reached = $visits >= $minPurchases;

        $row->visits = $visits;

        $row->is_repeat = $listed || $reached;

        $row->qualified_by = $listed
            ? 'list'
            : ($reached ? 'purchases' : null);

        $row->repeat_min = $minPurchases;

        return $row;
    }

    /**
     * Validate customer information.
     *
     * Phone numbers are normalized to digits only.
     * Duplicate phone numbers are not allowed.
     */
    private function validated(
        Request $request,
        ?int $ignoreId = null
    ): array {
        $phone = preg_replace(
            '/\D+/',
            '',
            (string) $request->input('ContactNumber')
        );

        $request->merge([
            'CustomerName' => $this->cleanName(
                (string) $request->input('CustomerName')
            ),

            'ContactNumber' => $phone !== ''
                ? $phone
                : null,
        ]);

        return $request->validate([
            'CustomerName' => [
                'required',
                'string',
                'max:255'
            ],

            'ContactNumber' => [
                'nullable',
                'string',
                'min:7',
                'max:15',
                Rule::unique(
                    'customers',
                    'ContactNumber'
                )->ignore(
                    $ignoreId,
                    'CustomerID'
                ),
            ],

            'Address' => [
                'nullable',
                'string',
                'max:255'
            ],
        ], [
            'ContactNumber.unique' =>
                'That phone number already belongs to another customer.',

            'ContactNumber.min' =>
                'Phone number looks too short.',
        ]);
    }
}
