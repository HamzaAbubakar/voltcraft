<?php

namespace App\Http\Controllers;

use App\Models\CashTransaction;
use App\Models\InventoryItem;
use App\Models\User;
use Illuminate\View\View;

class ZakatCalculatorController extends Controller
{
    public function index(): View
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        $canAccessCash = $user->canAccessPage('cash');
        $canAccessInventory = $user->canAccessPage('inventory');

        $cashInHand = null;
        if ($canAccessCash) {
            $cashInTotal = (float) CashTransaction::query()->where('type', 'cash_in')->sum('amount');
            $cashOutTotal = (float) CashTransaction::query()->where('type', 'cash_out')->sum('amount');
            $cashInHand = round(max(0, $cashInTotal - $cashOutTotal), 2);
        }

        $inventoryValue = null;
        if ($canAccessInventory) {
            $inventoryValue = round((float) InventoryItem::query()
                ->selectRaw('COALESCE(SUM(quantity_on_hand * unit_cost), 0) as inventory_value')
                ->value('inventory_value'), 2);
        }

        return view('zakat.index', [
            'dbCashInHand' => $cashInHand,
            'dbInventoryValue' => $inventoryValue,
        ]);
    }
}
