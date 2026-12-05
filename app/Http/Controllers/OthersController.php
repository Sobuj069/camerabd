<?php

namespace App\Http\Controllers;

use App\Models\Unit;
use App\Models\Brand;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Customer;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\InvoiceItem;
use App\Models\Supplier;
use App\Models\Variation;
use App\Models\BankAccount;
use App\Models\UsedProduct;
use App\Models\SerialNumber;
use Illuminate\Http\Request;
use App\Models\BranchProduct;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Picqer\Barcode\BarcodeGeneratorSVG;

class OthersController extends Controller
{
    
     public function customerPrintInvoice($id)
    {

        $invoice = Invoice::with('customer', 'user', 'invoiceItems')
                            ->where('unique_id', $id)->first();
        return view('backend.pages.invoice.online-invoice',compact('invoice'));
    }
    
    public function statusUpdate(Request $request)
    {
        // validation
        // dd($request->all());
        $validated = $request->validate([
            'id' => 'required',
            'status' => 'required',
            'model' => 'required',
        ]);

        if ($validated) {
            $model = "\App\Models\\" . $request->model;
            $data = $model::find($request->id);
            $data->status = $request->status;
            $data->save();
            return response()->json([
                'status' => 'success',
                'message' => 'Status updated successfully',
            ]);
        } else {
            return response()->json([
                'status' => 'error',
                'message' => 'Something went wrong',
            ]);
        }
    }

    public function getProductBySupplier($supplier_id)
    {
        $purchaseIds = \App\Models\Purchase::where('supplier_id', $supplier_id)->pluck('id')->toArray();
        $productIds = !empty($purchaseIds)
            ? \App\Models\PurchaseItem::whereIn('purchase_id', $purchaseIds)->distinct()->pluck('product_id')->toArray()
            : [];

        if (\Illuminate\Support\Facades\Schema::hasColumn('products', 'supplier_id')) {
            $directIds = Product::where('supplier_id', $supplier_id)->pluck('id')->toArray();
            $productIds = array_values(array_unique(array_merge($productIds, $directIds)));
        }

        if (empty($productIds)) {
            return response()->json([]);
        }

        $products = Product::whereIn('id', $productIds)
            ->with('unit.related_unit')
            ->when(env('APP_IMEI') != 'yes', function ($query) {
                return $query->where(function($q) {
                    $q->where('imei', '!=', 1)->orWhereNull('imei');
                });
            })
            ->where('status', 1)
            ->orderBy('name', 'asc')
            ->get();
        return response()->json($products);
    }

    public function productSearch(Request $request)
    {
        $userBranchId   = auth()->user()->branch_id;
        $filterBranchId = session('branch_filter_id', auth()->user()->branch_id);
        $query          = trim(request('req'));

        // --- Variation barcode resolution ---
        // If the scanned code matches a concatenated variation barcode (product_barcode + variation_id)
        // return only that parent product with matched_variation_id set.
        $resolved = resolveProductAndVariationFromBarcode($query);
        if ($resolved['product_id']) {
            $product = Product::where('id', $resolved['product_id'])
                ->with('unit.related_unit')
                ->where('status', 1)
                ->where('is_service', 0)
                ->first();
            if ($product) {
                $product->stock_qty_text    = product_stock($product);
                $product->stock_qty         = (float) $product->stock_qty_text;
                $product->matched_variation_id = $resolved['variation_id'];
                return response()->json([$product]);
            }
        }

        $matchingProductIds = [];
        if (!empty($query) && strlen($query) >= 2) {
            $cleanQuery = trim($query);
            $serialProductIds = SerialNumber::where('serial', 'LIKE', "%{$cleanQuery}%")
                ->pluck('product_id')->toArray();

            $purchaseProductIds = [];
            $invoiceProductIds  = [];
            if (preg_match('/[0-9]{3,}/', $cleanQuery)) {
                $purchaseProductIds = PurchaseItem::where('imei', 'LIKE', "%{$cleanQuery}%")
                    ->pluck('product_id')->toArray();
                $invoiceProductIds  = InvoiceItem::where('imei', 'LIKE', "%{$cleanQuery}%")
                    ->pluck('product_id')->toArray();
            }

            $productImeiIds = Product::where('imei', 'LIKE', "%{$cleanQuery}%")
                ->pluck('id')->toArray();

            $matchingProductIds = array_unique(array_merge($serialProductIds, $purchaseProductIds, $invoiceProductIds, $productImeiIds));
        }

        $activeBranchId = ($userBranchId == 1 && $filterBranchId) ? $filterBranchId : $userBranchId;
        $branchProductIds = BranchProduct::where('branch_id', $activeBranchId)->pluck('product_id');

        if (strtolower($query) == 'out of stock') {
            $products = Product::where('is_service', 0)
                ->whereIn('id', $branchProductIds)
                ->with('unit.related_unit')
                ->where('status', 1)
                ->get()
                ->filter(fn ($p) => (float) product_stock($p) <= 0)
                ->take(10)
                ->map(function ($product) {
                    $product->stock_qty_text = product_stock($product);
                    $product->stock_qty      = (float) product_fake_stock_val($product);
                    return $product;
                });
        } else {
            $products = Product::where('is_service', 0)
                ->whereIn('id', $branchProductIds)
                ->with('unit.related_unit')
                ->where(function ($q) use ($query, $matchingProductIds) {
                    $q->where('name', 'LIKE', "%$query%")
                        ->orWhere('barcode', 'LIKE', "$query%");
                    if (!empty($matchingProductIds)) {
                        $q->orWhereIn('id', $matchingProductIds);
                    }
                })
                ->when(env('APP_IMEI') != 'yes', function ($q) {
                    return $q->where(function ($qq) {
                        $qq->where('imei', '!=', 1)->orWhereNull('imei');
                    });
                })
                ->where('status', 1)
                ->limit(10)
                ->get()
                ->map(function ($product) {
                    $product->stock_qty_text = product_stock($product);
                    $product->stock_qty      = (float) product_fake_stock_val($product);
                    return $product;
                });
        }

        return response()->json($products);
    }
    
    public function transProductSearchDetails($my_id, $branch_id)
    {
        $data['product'] = Product::where('id', $my_id)->with('unit.related_unit')->where('status', 1)->limit(10)->first();
        $product = Product::with('unit.related_unit')->where('status', 1)->where('is_service', 0)->where('id', $my_id)->first();
        $data['variations'] = Variation::where('product_id', $my_id)->get();
        $data['imeis'] = SerialNumber::where('product_id', $my_id)->where('status', 1)->pluck('serial');
        $data['brand'] = Brand::find($data['product']->brand_id);

        return response()->json($data);
    }

    public function scProductSearch(Request $request)
    {
        $userBranchId   = auth()->user()->branch_id;
        $filterBranchId = $request->branch_id ?? session('branch_filter_id', null);
        $query          = trim($request->get('req', request('req', '')));

        if ($query === '') {
            return response()->json([]);
        }

        // --- Variation barcode resolution ---
        $resolved = resolveProductAndVariationFromBarcode($query);
        if ($resolved['product_id']) {
            $product = Product::where('id', $resolved['product_id'])
                ->with('unit.related_unit')
                ->where('status', 1)
                ->where('is_service', 0)
                ->first();
            if ($product) {
                $product->stock_qty_text       = product_stock($product);
                $product->stock_qty            = (float) $product->stock_qty_text;
                $product->matched_variation_id = $resolved['variation_id'];
                return response()->json([$product]);
            }
        }

        $matchingProductIds = [];
        if (strlen($query) >= 2) {
            $cleanQuery = trim($query);
            $serialProductIds = SerialNumber::where('serial', 'LIKE', "%{$cleanQuery}%")
                ->pluck('product_id')->toArray();

            $purchaseProductIds = [];
            $invoiceProductIds  = [];
            if (preg_match('/[0-9]{3,}/', $cleanQuery)) {
                $purchaseProductIds = PurchaseItem::where('imei', 'LIKE', "%{$cleanQuery}%")
                    ->pluck('product_id')->toArray();
                $invoiceProductIds  = InvoiceItem::where('imei', 'LIKE', "%{$cleanQuery}%")
                    ->pluck('product_id')->toArray();
            }

            $productImeiIds = Product::where('imei', 'LIKE', "%{$cleanQuery}%")
                ->pluck('id')->toArray();

            $matchingProductIds = array_unique(array_merge($serialProductIds, $purchaseProductIds, $invoiceProductIds, $productImeiIds));
        }

        $activeBranchId = ($userBranchId == 1 && $filterBranchId && $filterBranchId != 1) ? $filterBranchId : $userBranchId;
        $branchProductIds = BranchProduct::where('branch_id', $activeBranchId)->pluck('product_id');

        // Fallback for Super Admin (branch_id = 1) or branches without mapped products
        if ($branchProductIds->isEmpty() && ($userBranchId == 1 || $activeBranchId == 1)) {
            $branchProductIds = BranchProduct::where('branch_id', 2)->pluck('product_id');
        }

        $productQuery = Product::where('is_service', 0)
            ->with('unit.related_unit')
            ->where('status', 1);

        if ($branchProductIds->isNotEmpty()) {
            $productQuery->whereIn('id', $branchProductIds);
        }

        if (strtolower($query) == 'out of stock') {
            $products = $productQuery->get()
                ->filter(function ($product) {
                    return (float) product_stock($product) <= 0;
                })
                ->take(10)
                ->map(function ($product) {
                    $product->stock_qty_text = product_stock($product);
                    $product->stock_qty = (float) product_fake_stock_val($product);
                    return $product;
                });
        } else {
            $rawWords = preg_split('/[\s,\-_]+/', $query);
            $words = array_values(array_filter($rawWords, function($w) {
                return strlen(trim($w)) >= 2;
            }));

            // Step 1: Direct search (exact name/barcode/matching IMEIs or all words match)
            $directQuery = clone $productQuery;
            $products = $directQuery
                ->where(function ($q) use ($query, $words, $matchingProductIds) {
                    $q->where('name', 'LIKE', "%$query%")
                        ->orWhere('barcode', 'LIKE', "$query%");
                    if (!empty($matchingProductIds)) {
                        $q->orWhereIn('id', $matchingProductIds);
                    }
                    if (count($words) > 1) {
                        $q->orWhere(function($sub) use ($words) {
                            foreach ($words as $w) {
                                $sub->where('name', 'LIKE', "%{$w}%");
                            }
                        });
                    }
                })
                ->when(env('APP_IMEI') != 'yes', function ($query) {
                    return $query->where(function ($q) {
                        $q->where('imei', '!=', 1)->orWhereNull('imei');
                    });
                })
                ->limit(10)
                ->get();

            // Step 2: Fallback smart search for multi-word queries (e.g. typos or extra words like 'MATAL BODY')
            if ($products->isEmpty() && count($words) > 1) {
                $sigWords = array_values(array_filter($words, function($w) {
                    return strlen($w) >= 3;
                }));
                if (empty($sigWords)) {
                    $sigWords = $words;
                }

                $fallbackQuery = clone $productQuery;
                $fallbackQuery->where(function($q) use ($sigWords) {
                    foreach ($sigWords as $w) {
                        $q->orWhere('name', 'LIKE', "%{$w}%");
                    }
                });

                if (env('APP_IMEI') != 'yes') {
                    $fallbackQuery->where(function ($q) {
                        $q->where('imei', '!=', 1)->orWhereNull('imei');
                    });
                }

                $cases = [];
                foreach ($sigWords as $w) {
                    $cases[] = "CASE WHEN `name` LIKE '%" . addslashes($w) . "%' THEN 1 ELSE 0 END";
                }
                $scoreRaw = implode(' + ', $cases);
                $products = $fallbackQuery->orderByRaw("($scoreRaw) DESC")->limit(10)->get();
            }

            $products = $products->map(function ($product) {
                $product->stock_qty_text = product_stock($product);
                $product->stock_qty = (float) product_fake_stock_val($product);
                return $product;
            });
        }
        return response()->json($products);
    }

    public function serialSearch(Request $request)
    {
        $query = request('req');
        $query = trim($query);
        $imeis = SerialNumber::where('serial', 'LIKE', "%$query%")->get();
        // $query = $query->product_id;
        // $products = Product::where('id',$imeis->product_id)->first();
        // return $query;
        return response()->json($imeis);
    }


    public function serialSearchDetails($my_id)
    {
        $imeis_first = SerialNumber::where('serial', 'LIKE', "%$my_id%")->first();
        if (!$imeis_first) {
            $pi = PurchaseItem::where('imei', 'LIKE', "%$my_id%")->first();
            if ($pi) {
                $data['product'] = Product::where('id', $pi->product_id)->with('unit.related_unit')->first();
            }
        } else {
            $data['product'] = Product::where('is_service', 0)->where('id', $imeis_first->product_id)->with('unit.related_unit')->first();
        }

        if (isset($data['product'])) {
            $data['product']->load('warranty');
            $data['imeis'] = $this->getProductImeis($data['product']->id);
            $data['stock_qty'] = product_stock_check($data['product']);
            
            // Set specific serial warranty if found
            if ($imeis_first && !empty($imeis_first->warranty_value)) {
                $data['product']->warranty_value = $imeis_first->warranty_value;
                $data['product']->warranty_unit = $imeis_first->warranty_unit;
            } elseif ($data['product']->warranty) {
                $data['product']->warranty_value = $data['product']->warranty->duration;
                $data['product']->warranty_unit = $data['product']->warranty->period;
            }

            return response()->json($data);
        }
        
        return response()->json(['error' => 'Product not found'], 404);
    }

    private function getProductImeis($product_id)
    {
        $userBranchId = auth()->user() ? auth()->user()->branch_id : 1;
        $filterBranchId = session('branch_filter_id', $userBranchId);
        $branchId = ($userBranchId == 1 && $filterBranchId) ? $filterBranchId : $userBranchId;

        // 1. Gather all SOLD individual IMEIs across non-cancelled invoices
        $soldImeisRaw = InvoiceItem::where('product_id', $product_id)
            ->whereHas('invoice', function ($q) {
                $q->where('status', '!=', 2);
            })
            ->pluck('imei')
            ->toArray();

        $soldMap = [];
        foreach ($soldImeisRaw as $raw) {
            if (empty($raw)) continue;
            $parts = preg_split('/[,\s\r\n\/]+/', (string) $raw);
            foreach ($parts as $p) {
                $p = trim($p);
                if ($p !== '') {
                    $soldMap[$p] = true;
                }
            }
        }

        // 2. Query available IMEIs from SerialNumber table (status = 1)
        $serialQuery = SerialNumber::where('product_id', $product_id)
            ->where('status', 1);

        if ($branchId) {
            $serialQuery->where(function ($q) use ($branchId) {
                $q->where('branch_id', $branchId)->orWhereNull('branch_id');
            });
        }

        $serialRecords = $serialQuery->get();
        $resultList = [];
        $seenSerials = [];

        foreach ($serialRecords as $sr) {
            $serialStr = trim((string) $sr->serial);
            if ($serialStr === '') continue;

            // Check if any sub-part (e.g. 16 or 18) is sold
            $subParts = preg_split('/[,\s\r\n\/]+/', $serialStr);
            $isSold = false;
            foreach ($subParts as $sp) {
                $sp = trim($sp);
                if ($sp !== '' && isset($soldMap[$sp])) {
                    $isSold = true;
                    break;
                }
            }

            if (!$isSold && !isset($seenSerials[$serialStr])) {
                $seenSerials[$serialStr] = true;
                $resultList[] = (object) [
                    'serial' => $serialStr,
                    'warranty_value' => $sr->warranty_value ?? '',
                    'warranty_unit'  => $sr->warranty_unit ?? 'Month',
                ];
            }
        }

        // 3. Fallback to PurchaseItem if no serial_numbers table records match
        if (empty($resultList)) {
            $purchaseItemsQuery = PurchaseItem::where('product_id', $product_id)
                ->whereNotNull('imei');

            if ($branchId) {
                $purchaseItemsQuery->where(function ($q) use ($branchId) {
                    $q->where('branch_id', $branchId)->orWhereNull('branch_id');
                });
            }

            $purchaseItems = $purchaseItemsQuery->get();

            foreach ($purchaseItems as $pi) {
                $lines = preg_split('/[\r\n]+/', (string) $pi->imei);
                foreach ($lines as $line) {
                    $serialStr = trim($line);
                    if ($serialStr === '') continue;

                    $subParts = preg_split('/[,\s\r\n\/]+/', $serialStr);
                    $isSold = false;
                    foreach ($subParts as $sp) {
                        $sp = trim($sp);
                        if ($sp !== '' && isset($soldMap[$sp])) {
                            $isSold = true;
                            break;
                        }
                    }

                    if (!$isSold && !isset($seenSerials[$serialStr])) {
                        $seenSerials[$serialStr] = true;
                        $resultList[] = (object) [
                            'serial' => $serialStr,
                            'warranty_value' => $pi->warranty_value ?? '',
                            'warranty_unit'  => $pi->warranty_unit ?? 'Month',
                        ];
                    }
                }
            }
        }

        return collect($resultList);
    }

    public function productExchange(Request $request)
    {
        $query = request('req');
        $products = Product::where('name', 'LIKE', "%$query%")->orWhere('barcode', 'LIKE', "%$query%")->get();
        return response()->json($products);
    }

    public function usedProductSearch(Request $request)
    {
        $query = request('req');
        $products = UsedProduct::where('name', 'LIKE', "%$query%")->orWhere('barcode', 'LIKE', "%$query%")->where('status', 1)->limit(10)->get();
        return response()->json($products);
    }

    public function productSearchDetails($my_id)
    {
        $data['product'] = Product::where('id', $my_id)->with(['unit.related_unit', 'warranty'])->where('status', 1)->limit(10)->first();
        $data['stock_qty'] = product_stock_check($data['product']);
        $data['pure_stock'] = product_fake_stock_val($data['product']);
        $data['brand'] = Brand::find($data['product']->brand_id);

        $data['imeis'] = $this->getProductImeis($my_id);

        if ($data['product'] && $data['product']->warranty) {
            $data['warranty_value'] = $data['product']->warranty->duration;
            $data['warranty_unit'] = $data['product']->warranty->period;
            $data['product']->warranty_value = $data['product']->warranty->duration;
            $data['product']->warranty_unit = $data['product']->warranty->period;
        } elseif ($data['product'] && !empty($data['product']->warranty_value)) {
            $data['warranty_value'] = $data['product']->warranty_value;
            $data['warranty_unit'] = $data['product']->warranty_unit ?: 'Month';
        } else {
            // Latest Purchase Warranty for fallback
            $latestPurchase = PurchaseItem::where('product_id', $my_id)
                ->whereNotNull('warranty_value')
                ->orderBy('id', 'desc')
                ->first();
            
            if ($latestPurchase) {
                $data['warranty_value'] = $latestPurchase->warranty_value;
                $data['warranty_unit'] = $latestPurchase->warranty_unit;
                $data['product']->warranty_value = $latestPurchase->warranty_value;
                $data['product']->warranty_unit = $latestPurchase->warranty_unit;
            }
        }

        return response()->json($data);
    }

    public function scproductSearchDetails($my_id)
    {
        $request = request();
        $originalFilter = session('branch_filter_id');
        if ($request->branch_id && $request->branch_id != 1) {
            session(['branch_filter_id' => $request->branch_id]);
        }

        $data['product'] = Product::where('id', $my_id)
            ->with(['unit.related_unit', 'warranty'])
            ->first();

        $data['stock_qty'] = product_stock($data['product']);
        $data['pure_stock'] = product_fake_stock_val($data['product']);

        // Variation গুলো size name অনুযায়ী sort হবে
        $variations = $data['product']->product_variations()
            ->with(['size', 'color'])
            ->leftJoin('product_sizes', 'product_variations.size_id', '=', 'product_sizes.id')
            ->select('product_variations.*')
            ->orderBy('product_sizes.size', 'asc')
            ->get();

        $dataa = [];

        foreach ($variations as $variation) {
            $dataa[] = [
                'id' => $variation->id,
                'name' => $variation->product->name,
                'size' => $variation->size->size ?? '',
                'color' => $variation->color->color ?? '',
                'stock' => variation_stock($variation->id),
            ];
        }

        $data['variations'] = $dataa;
        $data['imeis'] = $this->getProductImeis($my_id);

        if ($data['product'] && $data['product']->warranty) {
            $data['warranty_value'] = $data['product']->warranty->duration;
            $data['warranty_unit'] = $data['product']->warranty->period;
            $data['product']->warranty_value = $data['product']->warranty->duration;
            $data['product']->warranty_unit = $data['product']->warranty->period;
        } elseif ($data['product'] && !empty($data['product']->warranty_value)) {
            $data['warranty_value'] = $data['product']->warranty_value;
            $data['warranty_unit'] = $data['product']->warranty_unit ?: 'Month';
        } else {
            // Latest Purchase Warranty for fallback
            $latestPurchase = PurchaseItem::where('product_id', $my_id)
                ->whereNotNull('warranty_value')
                ->orderBy('id', 'desc')
                ->first();
            
            if ($latestPurchase) {
                $data['warranty_value'] = $latestPurchase->warranty_value;
                $data['warranty_unit'] = $latestPurchase->warranty_unit;
                $data['product']->warranty_value = $latestPurchase->warranty_value;
                $data['product']->warranty_unit = $latestPurchase->warranty_unit;
            }
        }

        // Restore original filter
        session(['branch_filter_id' => $originalFilter]);

        return response()->json($data);
    }




    public function usedProductSearchDetails($my_id)
    {
        $data['product'] = UsedProduct::where('id', $my_id)->with('unit.related_unit')->where('status', 1)->limit(10)->first();
        $product = Product::with('unit.related_unit')->where('status', 1)->where('is_service', 0)->where('id', $my_id)->first();
        $data['stock_qty'] = used_product_stock_check($data['product']);
        // $data['brand'] = Brand::find($data['product']->brand_id);

        return response()->json($data);
    }

    public function productBarcode($code)
    {
        if (empty($code)) {
            $code = '00000000';
        }
        try {
            $generatorSVG = new BarcodeGeneratorSVG();
            $barcode = $generatorSVG->getBarcode($code, $generatorSVG::TYPE_CODE_128, 1.3, 20);
            return response()->json($barcode);
        } catch (\Exception $e) {
            return response()->json('');
        }
    }

    public function productUnit($my_id)
    {
        $unit = Unit::where('id', $my_id)->with('related_unit')->first();
        if ($unit->related_unit != NULL) {
            return response()->json($unit);
        }
    }

    public function posProducts(Request $request)
    {
        $userBranchId   = auth()->user()->branch_id;
        $filterBranchId = $request->branch_id ?? session('branch_filter_id', null);
        $activeBranchId = ($userBranchId == 1 && $filterBranchId && $filterBranchId != 1) ? $filterBranchId : $userBranchId;
        $showImei       = trim(strtolower(env('APP_IMEI'))) === 'yes';

        $productIds = \App\Models\BranchProduct::where('branch_id', $activeBranchId)->pluck('product_id');
        if ($productIds->isEmpty() && ($userBranchId == 1 || $activeBranchId == 1)) {
            $productIds = \App\Models\BranchProduct::where('branch_id', 2)->pluck('product_id');
        }

        $query = Product::where('status', 1)
            ->where('is_service', 0)
            ->with('unit:id,name,related_unit_id,related_value', 'unit.related_unit:id,name');

        if ($productIds->isNotEmpty()) {
            $query->whereIn('id', $productIds);
        }

        if ($request->filled('cat_id')) {
            $query->where('category_id', $request->cat_id);
        }

        if ($request->filled('search')) {
            $keyword = trim($request->search);
            $rawWords = preg_split('/[\s,\-_]+/', $keyword);
            $words = array_values(array_filter($rawWords, function($w) {
                return strlen(trim($w)) >= 2;
            }));

            $query->where(function ($q) use ($keyword, $words) {
                $q->where('name', 'LIKE', "%{$keyword}%")
                  ->orWhere('barcode', 'LIKE', "%{$keyword}%");
                if (count($words) > 1) {
                    $q->orWhere(function($sub) use ($words) {
                        foreach ($words as $w) {
                            $sub->where('name', 'LIKE', "%{$w}%");
                        }
                    });
                }
            });
        }

        if (!$showImei) {
            $query->where(function ($q) {
                $q->where('imei', '!=', 1)->orWhereNull('imei');
            });
        }

        $data['products'] = $query->orderBy('name', 'ASC')->paginate(12)->appends($request->only('cat_id', 'search'));

        return view('backend.pages.invoice.scat-products', $data);
    }

    public function productPosDetails($my_id)
    {
        $data['product'] = Product::where('id', $my_id)->with(['unit.related_unit', 'warranty'])->first();
        $data['stock_qty'] = product_stock_check($data['product']);
        $data['brand'] = Brand::find($data['product']->brand_id);
        $data['imeis'] = $this->getProductImeis($my_id);
        
        if ($data['product'] && $data['product']->warranty) {
            $data['product']->warranty_value = $data['product']->warranty->duration;
            $data['product']->warranty_unit = $data['product']->warranty->period;
        }

        // Latest Purchase Warranty for fallback
        if ($data['product'] && empty($data['product']->warranty_value)) {
            $latestPurchase = PurchaseItem::where('product_id', $my_id)
                ->whereNotNull('warranty_value')
                ->orderBy('id', 'desc')
                ->first();
            
            if ($latestPurchase) {
                $data['product']->warranty_value = $latestPurchase->warranty_value;
                $data['product']->warranty_unit = $latestPurchase->warranty_unit;
            }
        }

        return response()->json($data);
    }
    public function productScPosDetails($my_id)
    {
        try {
            $data['product'] = Product::where('id', $my_id)->with(['unit.related_unit', 'warranty'])->first();
            $data['stock_qty'] = product_stock($data['product']);
            $variations = $data['product']->product_variations()->with(['size', 'color'])->orderBy('variation_id')->get();
            $dataa = [];
     
            foreach ($variations as $variation) {
                $dataa[] = [
                    'id' => $variation->id,
                    'name' => $variation->product->name ?? $data['product']->name,
                    'size' => $variation->size->size ?? '',
                    'color' => $variation->color->color ?? '',
                    'stock' => variation_stock($variation->id)
                ];
            }
            $data['variations'] = $dataa;
            $data['imeis'] = $this->getProductImeis($my_id);
    
            if ($data['product'] && $data['product']->warranty) {
                $data['warranty_value'] = $data['product']->warranty->duration;
                $data['warranty_unit'] = $data['product']->warranty->period;
                $data['product']->warranty_value = $data['product']->warranty->duration;
                $data['product']->warranty_unit = $data['product']->warranty->period;
            } elseif ($data['product'] && !empty($data['product']->warranty_value)) {
                $data['warranty_value'] = $data['product']->warranty_value;
                $data['warranty_unit'] = $data['product']->warranty_unit ?: 'Month';
            } else {
                // Latest Purchase Warranty for fallback
                $latestPurchase = PurchaseItem::where('product_id', $my_id)
                    ->whereNotNull('warranty_value')
                    ->orderBy('id', 'desc')
                    ->first();
                
                if ($latestPurchase) {
                    $data['warranty_value'] = $latestPurchase->warranty_value;
                    $data['warranty_unit'] = $latestPurchase->warranty_unit;
                    $data['product']->warranty_value = $latestPurchase->warranty_value;
                    $data['product']->warranty_unit = $latestPurchase->warranty_unit;
                }
            }
    
            return response()->json($data);
        } catch (\Exception $e) {
            return response()->json([
                'error' => true,
                'message' => $e->getMessage()
            ], 500);
        }
    }

    public function getToAccount(Request $request)
    {
        $from_bank_id = $request->from_bank_id;
        $data = BankAccount::whereNot('id', $from_bank_id)->get();
        return response()->json($data);
    }

    public function getAccountBalance(Request $request)
    {
        $bank_id = $request->bank_id;
        $data['balance'] = current_balance($bank_id);
        return response()->json($data);
    }

    public function getCustomerAccountBalance($my_id)
    {
        $customer = Customer::where('id', $my_id)->first();
        $due_invoice = Invoice::where('customer_id', $my_id)->where('status', 0)->count('id');
        $invoice_due = Invoice::where('customer_id', $my_id)->where('status', 0)->sum('total_due');
        $data['customer_name'] = $customer->name;
        $data['due_invoice'] = $due_invoice;
        $data['invoice_due'] = $invoice_due;
        $data['walletBalance'] = open_balance_customer($my_id, $customer->due_amount);
        $data['total_due'] = $data['invoice_due'] + $data['walletBalance'];
        return response()->json($data);
    }

    public function getSupplierAccountBalance($my_id)
    {
        $supplier = Supplier::where('id', $my_id)->first();
        $due_purchase = Purchase::where('supplier_id', $my_id)->where('status', 0)->count('id');
        $purchase_due = Purchase::where('supplier_id', $my_id)->where('status', 0)->sum('total_due');
        $data['supplier_name'] = $supplier->name;
        $data['due_purchase'] = $due_purchase;
        $data['purchase_due'] = $purchase_due;
        $data['walletBalance'] = open_balance_supplier($my_id, $supplier->due_amount, $supplier->advance_amount);
        return response()->json($data);
    }
    public function findCustomerDue(Request $request)
    {
        $customerId = $request->customer_id;
        $customer = Customer::where('id', $customerId)->first();
        $openingDue =  open_balance_customer($customerId, $customer->open_receivable, $customer->open_payable);
        $invDue = Invoice::where('customer_id', $customerId)->where('status', 0)->sum('total_due');

        $totalDue = $openingDue + $invDue;

        return response()->json(['total_due' => $totalDue]);
    }

    public function getCustomerVehicles(Request $request)
    {
        $customerId = $request->customer_id;
        $vehicles = \App\Models\Vehicle::where('customer_id', $customerId)
            ->whereNotNull('reg_no')
            ->where('reg_no', '!=', '')
            ->select('id', 'vehicle_name', 'reg_no', 'model')
            ->get();
        return response()->json(['vehicles' => $vehicles]);
    }

    public function downloadBackup(Request $request)
    {
        if (env('APP_MODE') == 'demo') {
            session()->flash('error', 'This Feature is not available in Demo');
            return back();
        }
        $files = Storage::files(config('app.name'));
        foreach ($files as $file) {
            Storage::delete($file);
        }

        Artisan::call('backup:run', ['--only-db' => true]);
        $files = Storage::files(config('app.name'));
        if ($files != null) {
            logActivity('Download Backup', "Database backup file downloaded: " . $files[0]);
            return Storage::download($files[0]);
        } else {
            session()->flash('warning', 'Database not backed up');
            return back();
        }
    }

    public function checkImeiDuplicates(Request $request)
    {
        $imeis = $request->imeis;
        if (!is_array($imeis)) {
            $imeis = [];
        }
        $excludePurchaseId = $request->exclude_purchase_id;

        $query = \App\Models\SerialNumber::query();
        if ($excludePurchaseId) {
            $query->where('purchase_id', '!=', $excludePurchaseId);
        }

        $allSerials = $query->pluck('serial')->toArray();
        $duplicates = [];

        foreach ($imeis as $token) {
            $token = trim($token);
            if (empty($token)) continue;
            foreach ($allSerials as $serialStr) {
                $existingTokens = array_filter(array_map('trim', preg_split('/[\s,\/]+/', $serialStr)));
                if (in_array($token, $existingTokens)) {
                    $duplicates[] = $token;
                    break;
                }
            }
        }

        return response()->json(['duplicates' => array_values(array_unique($duplicates))]);
    }

    public function getInvoiceItemCandidateImeis(Request $request)
    {
        $productId = $request->product_id;
        $invoiceId = $request->invoice_id;

        $invoice = $invoiceId ? \App\Models\Invoice::find($invoiceId) : null;

        // Resolve branch: If branch is 1 (Admin/Head Office with no physical inventory), fallback to session branch or store branch (2)
        $branchId = null;
        if ($invoice && $invoice->branch_id && (int) $invoice->branch_id !== 1) {
            $branchId = (int) $invoice->branch_id;
        } else {
            $sessionBranch = session('branch_filter_id');
            if ($sessionBranch && (int) $sessionBranch !== 1) {
                $branchId = (int) $sessionBranch;
            } elseif (auth()->check() && (int) auth()->user()->branch_id !== 1) {
                $branchId = (int) auth()->user()->branch_id;
            } else {
                $branchId = 2; // Default store branch (Baitul Mukarram Flagship)
            }
        }

        // 1. Get currently selected IMEIs for this invoice and product
        $currentImeis = [];
        if ($invoiceId) {
            $invoiceItems = \App\Models\InvoiceItem::where('invoice_id', $invoiceId)
                ->where('product_id', $productId)
                ->pluck('imei')
                ->toArray();
            foreach ($invoiceItems as $raw) {
                if (empty($raw)) continue;
                $parts = preg_split('/[\r\n,]+/', (string) $raw);
                foreach ($parts as $p) {
                    $p = trim($p);
                    if ($p !== '') $currentImeis[] = $p;
                }
            }
            $currentImeis = array_values(array_unique($currentImeis));
        }

        // 2. Map all SOLD IMEIs from other active invoices (exclude current invoice)
        $soldQuery = \App\Models\InvoiceItem::where('product_id', $productId)
            ->whereNotNull('imei')
            ->whereHas('invoice', fn($q) => $q->where('status', '!=', 2));
        if ($invoiceId) {
            $soldQuery->where('invoice_id', '!=', $invoiceId);
        }
        $soldImeisRaw = $soldQuery->pluck('imei')->toArray();

        $soldMap = [];
        foreach ($soldImeisRaw as $raw) {
            if (empty($raw)) continue;
            $parts = preg_split('/[\r\n,]+/', (string) $raw);
            foreach ($parts as $p) {
                $p = trim($p);
                if ($p !== '') $soldMap[$p] = true;
            }
        }

        // Damaged IMEIs
        $damagedImeisRaw = \App\Models\DamageItem::where('product_id', $productId)
            ->whereNotNull('imei')
            ->pluck('imei')
            ->toArray();
        foreach ($damagedImeisRaw as $raw) {
            if (empty($raw)) continue;
            $parts = preg_split('/[\r\n,]+/', (string) $raw);
            foreach ($parts as $p) {
                $p = trim($p);
                if ($p !== '') $soldMap[$p] = true;
            }
        }

        // Transferred Out IMEIs
        $transQuery = \App\Models\TransferItem::where('product_id', $productId)->whereNotNull('imei');
        if ($branchId) {
            $transQuery->where('from_branch_id', $branchId);
        }
        $transImeisRaw = $transQuery->pluck('imei')->toArray();
        foreach ($transImeisRaw as $raw) {
            if (empty($raw)) continue;
            $parts = preg_split('/[\r\n,]+/', (string) $raw);
            foreach ($parts as $p) {
                $p = trim($p);
                if ($p !== '') $soldMap[$p] = true;
            }
        }

        // 3. Stocked IMEIs from SerialNumber table
        $stockedImeis = [];
        $snQuery = \App\Models\SerialNumber::where('product_id', $productId);
        if ($branchId) {
            $snBranchQuery = (clone $snQuery)->where(fn($q) => $q->where('branch_id', $branchId)->orWhereNull('branch_id'));
            $snRecords = $snBranchQuery->get();
            if ($snRecords->isEmpty()) {
                $snRecords = $snQuery->get();
            }
        } else {
            $snRecords = $snQuery->get();
        }

        foreach ($snRecords as $sr) {
            $s = trim((string) $sr->serial);
            if ($s !== '') $stockedImeis[] = $s;
        }

        // Fallback / Supplement with PurchaseItem table
        $piQuery = \App\Models\PurchaseItem::where('product_id', $productId)->whereNotNull('imei');
        if ($branchId) {
            $piBranchQuery = (clone $piQuery)->where(fn($q) => $q->where('branch_id', $branchId)->orWhereNull('branch_id'));
            $piRecords = $piBranchQuery->get();
            if ($piRecords->isEmpty()) {
                $piRecords = $piQuery->get();
            }
        } else {
            $piRecords = $piQuery->get();
        }

        foreach ($piRecords as $pi) {
            $lines = preg_split('/[\r\n,]+/', (string) $pi->imei);
            foreach ($lines as $line) {
                $s = trim($line);
                if ($s !== '') $stockedImeis[] = $s;
            }
        }

        $stockedImeis = array_values(array_unique($stockedImeis));

        // 4. Available = Stocked - Sold to other invoices
        $availableImeis = [];
        foreach ($stockedImeis as $s) {
            if (!isset($soldMap[$s])) {
                $availableImeis[] = $s;
            }
        }

        return response()->json([
            'current' => $currentImeis,
            'available' => array_values($availableImeis)
        ]);
    }

    public function getQuotationItemCandidateImeis(Request $request)
    {
        $productId = $request->product_id;
        $quotationId = $request->quotation_id;

        $quotation = $quotationId ? \App\Models\Quotation::find($quotationId) : null;

        // Resolve branch: If branch is 1 (Admin/Head Office with no physical inventory), fallback to session branch or store branch (2)
        $branchId = null;
        if ($quotation && $quotation->branch_id && (int) $quotation->branch_id !== 1) {
            $branchId = (int) $quotation->branch_id;
        } else {
            $sessionBranch = session('branch_filter_id');
            if ($sessionBranch && (int) $sessionBranch !== 1) {
                $branchId = (int) $sessionBranch;
            } elseif (auth()->check() && (int) auth()->user()->branch_id !== 1) {
                $branchId = (int) auth()->user()->branch_id;
            } else {
                $branchId = 2; // Default store branch (Baitul Mukarram Flagship)
            }
        }

        // 1. Get currently selected IMEIs for this quotation and product
        $currentImeis = [];
        if ($quotationId) {
            $quotationItems = \App\Models\QuotationItem::where('quotation_id', $quotationId)
                ->where('product_id', $productId)
                ->pluck('imei')
                ->toArray();
            foreach ($quotationItems as $raw) {
                if (empty($raw)) continue;
                $parts = preg_split('/[\r\n,]+/', (string) $raw);
                foreach ($parts as $p) {
                    $p = trim($p);
                    if ($p !== '') $currentImeis[] = $p;
                }
            }
            $currentImeis = array_values(array_unique($currentImeis));
        }

        // 2. Map all SOLD IMEIs from active invoices
        $soldImeisRaw = \App\Models\InvoiceItem::where('product_id', $productId)
            ->whereNotNull('imei')
            ->whereHas('invoice', fn($q) => $q->where('status', '!=', 2))
            ->pluck('imei')
            ->toArray();

        $soldMap = [];
        foreach ($soldImeisRaw as $raw) {
            if (empty($raw)) continue;
            $parts = preg_split('/[\r\n,]+/', (string) $raw);
            foreach ($parts as $p) {
                $p = trim($p);
                if ($p !== '') $soldMap[$p] = true;
            }
        }

        // Damaged IMEIs
        $damagedImeisRaw = \App\Models\DamageItem::where('product_id', $productId)
            ->whereNotNull('imei')
            ->pluck('imei')
            ->toArray();
        foreach ($damagedImeisRaw as $raw) {
            if (empty($raw)) continue;
            $parts = preg_split('/[\r\n,]+/', (string) $raw);
            foreach ($parts as $p) {
                $p = trim($p);
                if ($p !== '') $soldMap[$p] = true;
            }
        }

        // Transferred Out IMEIs
        $transQuery = \App\Models\TransferItem::where('product_id', $productId)->whereNotNull('imei');
        if ($branchId) {
            $transQuery->where('from_branch_id', $branchId);
        }
        $transImeisRaw = $transQuery->pluck('imei')->toArray();
        foreach ($transImeisRaw as $raw) {
            if (empty($raw)) continue;
            $parts = preg_split('/[\r\n,]+/', (string) $raw);
            foreach ($parts as $p) {
                $p = trim($p);
                if ($p !== '') $soldMap[$p] = true;
            }
        }

        // 3. Stocked IMEIs from SerialNumber table
        $stockedImeis = [];
        $snQuery = \App\Models\SerialNumber::where('product_id', $productId);
        if ($branchId) {
            $snBranchQuery = (clone $snQuery)->where(fn($q) => $q->where('branch_id', $branchId)->orWhereNull('branch_id'));
            $snRecords = $snBranchQuery->get();
            if ($snRecords->isEmpty()) {
                $snRecords = $snQuery->get();
            }
        } else {
            $snRecords = $snQuery->get();
        }

        foreach ($snRecords as $sr) {
            $s = trim((string) $sr->serial);
            if ($s !== '') $stockedImeis[] = $s;
        }

        // Fallback / Supplement with PurchaseItem table
        $piQuery = \App\Models\PurchaseItem::where('product_id', $productId)->whereNotNull('imei');
        if ($branchId) {
            $piBranchQuery = (clone $piQuery)->where(fn($q) => $q->where('branch_id', $branchId)->orWhereNull('branch_id'));
            $piRecords = $piBranchQuery->get();
            if ($piRecords->isEmpty()) {
                $piRecords = $piQuery->get();
            }
        } else {
            $piRecords = $piQuery->get();
        }

        foreach ($piRecords as $pi) {
            $lines = preg_split('/[\r\n,]+/', (string) $pi->imei);
            foreach ($lines as $line) {
                $s = trim($line);
                if ($s !== '') $stockedImeis[] = $s;
            }
        }

        $stockedImeis = array_values(array_unique($stockedImeis));

        // 4. Available = Stocked - Sold to invoices
        $availableImeis = [];
        foreach ($stockedImeis as $s) {
            if (!isset($soldMap[$s])) {
                $availableImeis[] = $s;
            }
        }

        return response()->json([
            'current' => $currentImeis,
            'available' => array_values($availableImeis)
        ]);
    }
}


