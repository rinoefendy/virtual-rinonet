<?php

namespace App\Http\Controllers\Ops;

use App\Http\Controllers\Controller;
use App\Usecase\Ops\CentralAuthUsecase;
use App\Usecase\Ops\InventoryUsecase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class InventoryController extends Controller
{
    public function __construct(private readonly InventoryUsecase $inventory) {}

    public function index(Request $request)
    {
        $canManage = CentralAuthUsecase::can('inventory.manage');
        $canSeeFinancials = $canManage || CentralAuthUsecase::can('finance.full_view');
        $canBasic = $canSeeFinancials || CentralAuthUsecase::can('inventory.view_basic');
        abort_unless($canBasic, 403);

        return view('ops.inventory', $this->inventory->getPageData([
            'tab' => $request->query('tab'),
            'q' => $request->query('q'),
            'rack_id' => $request->query('rack_id'),
        ], (int) Auth::id(), $canManage, $canSeeFinancials));
    }

    public function storeItem(Request $request)
    {
        abort_unless(CentralAuthUsecase::can('inventory.manage'), 403);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:60', 'unique:stock_items,code'],
            'name' => ['required', 'string', 'max:160'],
            'category' => ['required', 'in:modem,kabel,aksesoris,perangkat,lainnya'],
            'unit' => ['required', 'string', 'max:24'],
            'rack_id' => ['nullable', 'integer', 'exists:stock_racks,id'],
            'supplier' => ['nullable', 'string', 'max:160'],
            'unit_price' => ['nullable', 'integer', 'min:0'],
            'min_stock' => ['nullable', 'numeric', 'min:0'],
            'is_serialized' => ['nullable', 'boolean'],
        ]);

        $this->inventory->saveItem($data);

        return redirect()->route('ops.inventory', ['tab' => 'gudang'])->with('success', 'Master barang berhasil ditambahkan.');
    }

    public function storeRack(Request $request)
    {
        abort_unless(CentralAuthUsecase::can('inventory.manage'), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);
        $this->inventory->saveRack($data['name'], $data['description'] ?? null);

        return redirect()->route('ops.inventory', ['tab' => 'gudang'])->with('success', 'Rak Office berhasil disimpan.');
    }

    public function stockIn(Request $request)
    {
        abort_unless(CentralAuthUsecase::can('inventory.manage'), 403);

        $data = $request->validate([
            'item_id' => ['required', 'integer', 'exists:stock_items,id'],
            'qty' => ['required', 'numeric', 'min:0.01'],
            'condition' => ['required', 'in:baru,bekas,rusak'],
            'supplier' => ['nullable', 'string', 'max:160'],
            'total_nominal' => ['nullable', 'integer', 'min:0'],
            'invoice_photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'invoice_photo.required' => 'Foto Nota/Struk wajib diunggah untuk verifikasi Admin Finance.',
        ]);

        $res = $this->inventory->recordStockIn(
            $data,
            $request->file('invoice_photo'),
            (int) Auth::id(),
            (string) Auth::user()->name
        );

        return redirect()->route('ops.inventory', ['tab' => 'gudang'])->with($res['ok'] ? 'success' : 'error', $res['message']);
    }

    public function verifyInvoice(Request $request, int $id)
    {
        // Strict Maker-Checker: ONLY Finance (finance.full_view) or Superadmin can verify!
        abort_unless(CentralAuthUsecase::can('finance.full_view'), 403);

        $data = $request->validate([
            'decision' => ['required', 'in:verified,rejected'],
            'finance_notes' => ['nullable', 'string', 'max:400'],
        ]);

        $res = $this->inventory->verifyInvoice($id, $data['decision'], $data['finance_notes'] ?? null, (int) Auth::id());

        return redirect()->route('ops.inventory', ['tab' => 'verifikasi'])->with($res['ok'] ? 'success' : 'error', $res['message']);
    }

    public function serahTas(Request $request)
    {
        abort_unless(CentralAuthUsecase::can('inventory.manage'), 403);

        $data = $request->validate([
            'item_id' => ['required', 'integer', 'exists:stock_items,id'],
            'qty' => ['required', 'numeric', 'min:0.01'],
            'condition' => ['required', 'in:baru,bekas'],
            'notes' => ['nullable', 'string', 'max:300'],
        ]);

        $res = $this->inventory->transferOfficeToTas(
            (int) $data['item_id'],
            (float) $data['qty'],
            $data['condition'],
            $data['notes'] ?? null,
            (int) Auth::id(),
            (string) Auth::user()->name
        );

        return redirect()->route('ops.inventory', ['tab' => 'gudang'])->with($res['ok'] ? 'success' : 'error', $res['message']);
    }

    public function storeRequest(Request $request)
    {
        abort_unless(CentralAuthUsecase::can('inventory.view_basic') || CentralAuthUsecase::can('inventory.manage'), 403);

        $data = $request->validate([
            'request_type' => ['required', 'in:harian,beli,pakai,kembali'],
            'item_id' => ['nullable', 'integer', 'exists:stock_items,id'],
            'custom_item_name' => ['nullable', 'string', 'max:160'],
            'qty' => ['required', 'numeric', 'min:0.01'],
            'condition' => ['nullable', 'in:baru,bekas,rusak'],
            'notes' => ['nullable', 'string', 'max:400'],
        ]);

        $res = $this->inventory->submitRequest($data, (int) Auth::id(), (string) Auth::user()->name);

        return back()->with($res['ok'] ? 'success' : 'error', $res['message']);
    }

    public function processRequest(Request $request, int $id)
    {
        abort_unless(CentralAuthUsecase::can('inventory.manage'), 403);

        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
        ]);

        $res = $this->inventory->processRequest($id, $data['decision'], (int) Auth::id(), (string) Auth::user()->name);

        return redirect()->route('ops.inventory', ['tab' => 'permintaan'])->with($res['ok'] ? 'success' : 'error', $res['message']);
    }

    public function scanBarcode(Request $request)
    {
        abort_unless(CentralAuthUsecase::can('inventory.manage'), 403);

        $data = $request->validate([
            'serial_code' => ['required', 'string', 'max:80'],
            'target_location' => ['required', 'in:office,tas,pelanggan,rma'],
            'condition' => ['required', 'in:baru,bekas,rusak'],
            'customer_name' => ['nullable', 'string', 'max:160'],
        ]);

        $res = $this->inventory->scanSerialMove(
            $data['serial_code'],
            $data['target_location'],
            $data['condition'],
            $data['customer_name'] ?? null,
            (int) Auth::id(),
            (string) Auth::user()->name
        );

        return redirect()->route('ops.inventory', ['tab' => 'barcode'])->with($res['ok'] ? 'success' : 'error', $res['message']);
    }

    public function printBarcodes(Request $request)
    {
        abort_unless(CentralAuthUsecase::can('inventory.manage') || CentralAuthUsecase::can('finance.full_view'), 403);

        $ids = array_filter(array_map('intval', explode(',', (string) $request->query('ids', ''))));
        $query = DB::table('stock_serials as s')
            ->join('stock_items as i', 'i.id', '=', 's.item_id')
            ->select('s.*', 'i.name as item_name', 'i.code as item_code')
            ->orderByDesc('s.id');

        if ($ids !== []) {
            $query->whereIn('s.id', $ids);
        } else {
            $query->limit(24);
        }

        return view('ops.barcode_print', [
            'serials' => $query->get()->all(),
        ]);
    }
}
