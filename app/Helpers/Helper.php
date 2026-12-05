<?php

use App\Models\Damage;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\UsedItem;
use App\Models\DamageItem;
use App\Models\ReturnItem;
use App\Models\AdjustStock;
use App\Models\BankAccount;
use App\Models\Customer;
use App\Models\InvoiceItem;
use App\Models\PurchaseItem;
use App\Models\TransferItem;
use App\Models\AdjustStockItem;
use App\Models\BankTransaction;
use App\Models\BusinessSetting;
use App\Models\UsedPurchaseItem;
use App\Models\ReturnPurchaseItem;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Picqer\Barcode\BarcodeGeneratorSVG;

function slugify($text)
{
    // replace non letter or digits by -
    $text = preg_replace('~[^\pL\d]+~u', '-', $text);

    // transliterate
    $text = iconv('utf-8', 'utf-8//IGNORE', $text);

    // remove unwanted characters
    $text = preg_replace('~[^-\w]+~', '', $text);

    // trim
    $text = trim($text, '-');

    // remove duplicate -
    $text = preg_replace('~-+~', '-', $text);

    // lowercase
    $text = strtolower($text);

    if (empty($text)) {
        return 'n-a';
    }

    return $text;
}

//get all route list
function get_route_list()
{
    //get all routes
    $routes = Route::getRoutes();
    $routeList = [];
    foreach ($routes as $route) {
        $routeName = explode('.', $route->getName());
        if (isset($routeName[1])) {
            $routeList[$routeName[0]][] = $routeName[1];
        }
    }
    //remove duplicate routes
    foreach ($routeList as $key => $value) {
        $routeList[$key] = array_unique($value);
    }
    // return response()->json($routeList);

    //remove unnecessary routes
    unset($routeList['login']);
    unset($routeList['logout']);
    unset($routeList['register']);
    unset($routeList['password']);
    unset($routeList['verification']);
    unset($routeList['password']);
    unset($routeList['user-profile-information']);
    unset($routeList['user-password']);
    unset($routeList['two-factor']);
    unset($routeList['profile']);
    unset($routeList['sanctum']);
    unset($routeList['livewire']);
    unset($routeList['ignition']);
    unset($routeList['store']);
    unset($routeList['get']);
    unset($routeList['expense-category']);
    unset($routeList['user-role']);
    unset($routeList['branch']);
    unset($routeList['switch']);
    //sort ascending
    ksort($routeList);


    //set all routes to false
    foreach ($routeList as $key => $value) {
        $routeList[$key] = array_fill_keys($value, false);
    }

    return $routeList;
}

function check_permission($routeName)
{
    if (auth()->check()) {
        $user = auth()->user();
        if ($user->isSuperAdmin() || $user->role_id == 1 || (isset($user->role) && $user->role->slug === 'admin')) {
            return true;
        }
    }
    $routeName = explode('.', $routeName);
    if (!isset($routeName[1])) return true;

    // Public/basic modules that do not require role permissions
    $publicModules = [
        'login', 'logout', 'register', 'password', 'verification',
        'user-profile-information', 'user-password', 'two-factor',
        'profile', 'sanctum', 'livewire', 'ignition', 'store', 'get',
        'expense-category', 'user-role', 'otp', 'banner'
    ];
    if (in_array($routeName[0], $publicModules)) {
        return true;
    }

    if (!auth()->user()->role) {
        return false;
    }
    $authUserPermissions = auth()->user()->role->permission;
    $authUserPermissions = json_decode($authUserPermissions, true);

    // Special handling for website-orders module
    if ($routeName[0] === 'website-orders') {
        if (isset($authUserPermissions['website-orders'][$routeName[1]])) {
            return (bool) $authUserPermissions['website-orders'][$routeName[1]];
        }
        // Fallback for roles configured before website-orders was introduced:
        // grant access if role can manage woocommerce or invoices
        if (isset($authUserPermissions['woocommerce']) || isset($authUserPermissions['invoice'])) {
            return true;
        }
        return false;
    }

    if (isset($authUserPermissions[$routeName[0]][$routeName[1]])) {
        if ($authUserPermissions[$routeName[0]][$routeName[1]] == true) {
            return true;
        } else {
            return false;
        }
    } else {
        return false;
    }
}

function main_menu_permission($menuName)
{
    if (auth()->check()) {
        $user = auth()->user();
        if ($user->isSuperAdmin() || $user->role_id == 1 || (isset($user->role) && $user->role->slug === 'admin')) {
            return true;
        }
    }
    if (!auth()->user()->role) {
        return false;
    }
    $authUserPermissions = auth()->user()->role->permission;
    $authUserPermissions = json_decode($authUserPermissions, true);

    if ($menuName === 'website-orders') {
        if (isset($authUserPermissions['website-orders'])) {
            foreach ($authUserPermissions['website-orders'] as $key => $value) {
                if ($value == true) {
                    return true;
                }
            }
        }
        if (isset($authUserPermissions['woocommerce']) || isset($authUserPermissions['invoice'])) {
            return true;
        }
        return false;
    }

    if (isset($authUserPermissions[$menuName])) {
        foreach ($authUserPermissions[$menuName] as $key => $value) {
            if ($value == true) {
                return true;
            }
        }
        return false;
    }
}


if (!function_exists('get_setting')) {
    function get_setting($key)
    {
        $settings = Cache::remember('business_settings', 86400, function () {
            return BusinessSetting::all();
        });

        $setting = $settings->where('type', $key)->first();

        return $setting?->value ?? "";
    }
}

if (!function_exists('apply_active_invoice_stock_filter')) {
    function apply_active_invoice_stock_filter($iq)
    {
        // Only exclude unapproved WooCommerce draft imports.
        // Cancel / Partial / Return order_status NEVER automatically changes stock —
        // stock is ONLY restored when explicitly returned via Scan to Update (is_return / rtn_main) or POS Return.
        $iq->where(function ($sq) {
            $sq->whereNull('sale_type')->orWhere('sale_type', '!=', 'WooCommerce');
        });

        return $iq;
    }
}

if (!function_exists('gross_invoiced_qty')) {
    function gross_invoiced_qty($product)
    {
        if (!$product || $product->is_service == 1) {
            return '0 Pcs';
        }
        $net = (float) invoiced_qty($product);
        $ret = (float) returned_qty($product);
        $gross = $net + $ret;
        return $gross . ' ' . ($product->unit->name ?? 'Pcs');
    }
}

//invoiced_qty
if (!function_exists('invoiced_qty')) {
    function invoiced_qty($product)
    {
        if ($product->is_service == 0) {
            $userBranchId = auth()->user()?->branch_id ?? 1;
            $filterBranchId = session('branch_filter_id', null);
            $targetBranch = ($userBranchId == 1) ? $filterBranchId : $userBranchId;

            $query = InvoiceItem::whereHas('invoice', function($iq) {
                apply_active_invoice_stock_filter($iq);
            })->where(function($iq2) {
                $iq2->whereNull('is_return')->orWhere('is_return', '!=', 1);
            })->where('product_id', $product->id);

            if ((int)$targetBranch === 2) {
                $query->where(function($q) {
                    $q->whereIn('branch_id', [2, 1, 0])
                      ->orWhereNull('branch_id');
                })->whereHas('invoice', function($iq) {
                    $iq->where(function($biq) {
                        $biq->whereIn('branch_id', [2, 1, 0])
                            ->orWhereNull('branch_id');
                    });
                });
            } elseif ($targetBranch) {
                $query->where(function($q) use ($targetBranch) {
                    $q->where('branch_id', $targetBranch)
                      ->orWhereHas('invoice', function($iq) use ($targetBranch) {
                          $iq->where('branch_id', $targetBranch);
                      });
                });
            }

            if (!$product->unit || $product->unit->related_unit == null) {
                $filteredItems = InvoiceItem::filterByFakeSale($query);
                $inv_stock = $filteredItems->sum(function ($item) {
                    $origMain = (float) ($item->main_qty ?? 0);
                    $rtnMain  = (float) ($item->rtn_main ?? 0);
                    if ($rtnMain > 0) {
                        return max(0.0, $origMain - $rtnMain);
                    }
                    return (float) (($item->actual_main !== null && (float)$item->actual_main > 0) ? $item->actual_main : $origMain);
                });
                $total_stock = $inv_stock;
                $data['stock_qty'] = $total_stock . ' ' . ($product->unit->name ?? 'Pcs');
            } else {
                //invoice
                $filteredItems = InvoiceItem::filterByFakeSale($query);
                $inv_stock_main = $filteredItems->sum(function ($item) {
                    $origMain = (float) ($item->main_qty ?? 0);
                    $rtnMain  = (float) ($item->rtn_main ?? 0);
                    if ($rtnMain > 0) {
                        return max(0.0, $origMain - $rtnMain);
                    }
                    return (float) (($item->actual_main !== null && (float)$item->actual_main > 0) ? $item->actual_main : $origMain);
                });
                $inv_total_sub = $filteredItems->sum(function ($item) {
                    $origSub = (float) ($item->sub_qty ?? 0);
                    $rtnSub  = (float) ($item->rtn_sub ?? 0);
                    if ($rtnSub > 0) {
                        return max(0.0, $origSub - $rtnSub);
                    }
                    return (float) ($item->actual_sub ?? $origSub);
                });
                
                $inv_total_main = (float)($inv_stock_main * $product->unit->related_value);

                $inv_total_stock = (float)($inv_total_main + $inv_total_sub);
                $total_stock = $inv_total_stock;
                $check = $total_stock / $product->unit->related_value;
                if (is_integer($check)) {
                    $data['stock_qty'] = $check . ' ' . $product->unit->name . ' 0 ' . $product->unit->related_unit->name;
                } else {
                    $main_value = floor($check) * $product->unit->related_value;
                    $sub_value = $total_stock - $main_value;
                    $data['stock_qty'] = floor($check) . ' ' . $product->unit->name . ' ' . $sub_value . ' ' . $product->unit->related_unit->name;
                }
            }
            return $data['stock_qty'];
        }
    }
}
//used product qty
if (!function_exists('used_qty')) {
    function used_qty($product)
    {
        if ($product->unit->related_unit  == null) {
            $inv_stock = UsedItem::where('product_id', $product->id)
                ->sum('main_qty');
            $total_stock = $inv_stock;
            $data['stock_qty'] = $total_stock . ' ' . $product->unit->name;
        } else {
            //invoice
            $inv_stock_main = UsedItem::with('invoice')
                ->where('product_id', $product->id)
                ->sum('main_qty');
            $inv_total_main = (float)($inv_stock_main * $product->unit->related_value);
            $inv_total_sub = UsedItem::with('invoice')
                ->where('product_id', $product->id)
                ->sum('sub_qty');
            $inv_total_stock = (float)($inv_total_main + $inv_total_sub);
            $total_stock = $inv_total_stock;
            $check = $total_stock / $product->unit->related_value;
            if (is_integer($check)) {
                $data['stock_qty'] = $check . ' ' . $product->unit->name . ' 0 ' . $product->unit->related_unit->name;
            } else {
                $main_value = floor($check) * $product->unit->related_value;
                $sub_value = $total_stock - $main_value;
                $data['stock_qty'] = floor($check) . ' ' . $product->unit->name . ' ' . $sub_value . ' ' . $product->unit->related_unit->name;
            }
        }
        return $data['stock_qty'];
    }
}

//returned_qty
if (!function_exists('returned_qty')) {
    function returned_qty($product)
    {
        if ($product->is_service == 0) {
            $userBranchId = auth()->user()?->branch_id ?? 1;
            $filterBranchId = session('branch_filter_id', null);
            $targetBranch = ($userBranchId == 1) ? $filterBranchId : $userBranchId;

            // 1. POS / In-store Return Items
            $query = ReturnItem::with('return.invoice')
                ->where('product_id', $product->id);

            if ((int)$targetBranch === 2) {
                $query->where(function($q) {
                    $q->whereIn('branch_id', [2, 1, 0])->orWhereNull('branch_id');
                });
            } elseif ($targetBranch) {
                $query->where('branch_id', $targetBranch);
            }

            // 2. Explicitly returned items via Scan to Update / Manual Return ONLY (is_return = 1 OR rtn_main > 0).
            // Never auto-counted from courier Cancel / Partial / Return order_status alone.
            $courierQuery = InvoiceItem::where('product_id', $product->id)
                ->whereHas('invoice', function ($iq) {
                    $iq->where(function($siq) {
                        $siq->whereNull('sale_type')->orWhere('sale_type', '!=', 'WooCommerce');
                    });
                })
                ->where(function ($q) {
                    $q->where('is_return', 1)
                      ->orWhere('rtn_main', '>', 0)
                      ->orWhere('rtn_sub', '>', 0);
                })
                ->whereDoesntHave('invoice.returns.returnItems', function ($riq) use ($product) {
                    $riq->where('product_id', $product->id);
                });

            if ((int)$targetBranch === 2) {
                $courierQuery->where(function($q) {
                    $q->whereIn('branch_id', [2, 1, 0])
                      ->orWhereNull('branch_id');
                })->whereHas('invoice', function($iq) {
                    $iq->where(function($biq) {
                        $biq->whereIn('branch_id', [2, 1, 0])
                            ->orWhereNull('branch_id');
                    });
                });
            } elseif ($targetBranch) {
                $courierQuery->where(function($q) use ($targetBranch) {
                    $q->where('branch_id', $targetBranch)
                      ->orWhereHas('invoice', function($iq) use ($targetBranch) {
                          $iq->where('branch_id', $targetBranch);
                      });
                });
            }

            if (!$product->unit || $product->unit->related_unit == null) {
                $posStock = (float) ReturnItem::filterByFakeSale($query)->sum('main_qty');
                $courierItems = InvoiceItem::filterByFakeSale($courierQuery);
                $courierStock = (float) $courierItems->sum(function ($item) {
                    if ((float)($item->rtn_main ?? 0) > 0) {
                        return (float) $item->rtn_main;
                    }
                    if ((int)($item->is_return ?? 0) === 1) {
                        return (float) (($item->main_qty !== null && (float)$item->main_qty > 0) ? $item->main_qty : ($item->actual_main ?? 0));
                    }
                    return 0.0;
                });
                $total_stock = $posStock + $courierStock;
                $data['stock_qty'] = $total_stock . ' ' . ($product->unit->name ?? 'Pcs');
            } else {
                //return
                $posItems = ReturnItem::filterByFakeSale($query);
                $posMain = (float) $posItems->sum('main_qty');
                $posSub  = (float) $posItems->sum('sub_qty');

                $courierItems = InvoiceItem::filterByFakeSale($courierQuery);
                $courierMain = (float) $courierItems->sum(function ($item) {
                    if ((float)($item->rtn_main ?? 0) > 0) {
                        return (float) $item->rtn_main;
                    }
                    if ((int)($item->is_return ?? 0) === 1) {
                        return (float) (($item->main_qty !== null && (float)$item->main_qty > 0) ? $item->main_qty : ($item->actual_main ?? 0));
                    }
                    return 0.0;
                });
                $courierSub = (float) $courierItems->sum(function ($item) {
                    if ((float)($item->rtn_sub ?? 0) > 0) {
                        return (float) $item->rtn_sub;
                    }
                    if ((int)($item->is_return ?? 0) === 1) {
                        return (float) ($item->sub_qty ?? $item->actual_sub ?? 0);
                    }
                    return 0.0;
                });

                $inv_stock_main = $posMain + $courierMain;
                $inv_total_sub = $posSub + $courierSub;

                $inv_total_main = (float)($inv_stock_main * $product->unit->related_value);
                $inv_total_stock = (float)($inv_total_main + $inv_total_sub);
                $total_stock = $inv_total_stock;
                $check = $total_stock / $product->unit->related_value;
                if (is_integer($check)) {
                    $data['stock_qty'] = $check . ' ' . $product->unit->name . ' 0 ' . $product->unit->related_unit->name;
                } else {
                    $main_value = floor($check) * $product->unit->related_value;
                    $sub_value = $total_stock - $main_value;
                    $data['stock_qty'] = floor($check) . ' ' . $product->unit->name . ' ' . $sub_value . ' ' . $product->unit->related_unit->name;
                }
            }
            return $data['stock_qty'];
        }
    }
}

if (!function_exists('return_pur_qty')) {
    function return_pur_qty($product)
    {
        if ($product->is_service == 0) {

            $userBranchId = auth()->check() && auth()->user() ? auth()->user()->branch_id : 2;
            $filterBranchId = session('branch_filter_id', $userBranchId);
            if ($product->unit->related_unit  == null) {
                if ($userBranchId == 1) {
                    if ($filterBranchId) {
                        $pur_stock = ReturnPurchaseItem::where('branch_id', $filterBranchId)->where('product_id', $product->id)
                            ->sum('main_qty');
                    } else {
                        $pur_stock = ReturnPurchaseItem::where('product_id', $product->id)
                            ->sum('main_qty');
                    }
                } else {
                    $pur_stock = ReturnPurchaseItem::where('branch_id', $userBranchId)->where('product_id', $product->id)
                        ->sum('main_qty');
                }
                $total_stock = $pur_stock;
                $data['stock_qty'] = $total_stock . ' ' . $product->unit->name;
            } else {
                if ($userBranchId == 1) {
                    if ($filterBranchId) {
                        $inv_stock_main = ReturnPurchaseItem::where('branch_id', $filterBranchId)->where('product_id', $product->id)
                            ->sum('main_qty');
                        $inv_total_sub = ReturnPurchaseItem::where('branch_id', $filterBranchId)->where('product_id', $product->id)
                            ->sum('sub_qty');
                    } else {
                        $inv_stock_main = ReturnPurchaseItem::where('product_id', $product->id)
                            ->sum('main_qty');
                        $inv_total_sub = ReturnPurchaseItem::where('product_id', $product->id)
                            ->sum('sub_qty');
                    }
                } else {
                    $inv_stock_main = ReturnPurchaseItem::where('branch_id', $userBranchId)->where('product_id', $product->id)
                        ->sum('main_qty');
                    $inv_total_sub = ReturnPurchaseItem::where('branch_id', $userBranchId)->where('product_id', $product->id)
                        ->sum('sub_qty');
                }
                //return

                $inv_total_main = (float)($inv_stock_main * $product->unit->related_value);
                $inv_total_stock = (float)($inv_total_main + $inv_total_sub);
                $total_stock = $inv_total_stock;
                $check = $total_stock / $product->unit->related_value;
                if (is_integer($check)) {
                    $data['stock_qty'] = $check . ' ' . $product->unit->name . ' 0 ' . $product->unit->related_unit->name;
                } else {
                    $main_value = floor($check) * $product->unit->related_value;
                    $sub_value = $total_stock - $main_value;
                    $data['stock_qty'] = floor($check) . ' ' . $product->unit->name . ' ' . $sub_value . ' ' . $product->unit->related_unit->name;
                }
            }
            return $data['stock_qty'];
        }
    }
}

// transfer quantity
if (!function_exists('stock_transfer_qty')) {
    function stock_transfer_qty($product)
    {
        if ($product->is_service == 0) {

            $userBranchId = auth()->check() && auth()->user() ? auth()->user()->branch_id : 2;
            $filterBranchId = session('branch_filter_id', $userBranchId);

            if ($product->unit->related_unit  == null) {
                if ($userBranchId == 1) {
                    if ($filterBranchId) {
                        $transfer_stock = TransferItem::where('from_branch_id', $filterBranchId)->where('product_id', $product->id)
                            ->sum('main_qty');
                    } else {
                        $transfer_stock = TransferItem::where('product_id', $product->id)
                            ->sum('main_qty');
                    }
                } else {
                    $transfer_stock = TransferItem::where('from_branch_id', $userBranchId)->where('product_id', $product->id)
                        ->sum('main_qty');
                }
                $total_stock = $transfer_stock;
                $data['stock_qty'] = $total_stock . ' ' . $product->unit->name;
            } else {
                if ($userBranchId == 1) {
                    if ($filterBranchId) {
                        $inv_stock_main = TransferItem::where('from_branch_id', $filterBranchId)->where('product_id', $product->id)
                            ->sum('main_qty');
                        $inv_total_sub = TransferItem::where('from_branch_id', $filterBranchId)->where('product_id', $product->id)
                            ->sum('sub_qty');
                    } else {
                        $inv_stock_main = TransferItem::where('product_id', $product->id)
                            ->sum('main_qty');
                        $inv_total_sub = TransferItem::where('product_id', $product->id)
                            ->sum('sub_qty');
                    }
                } else {
                    $inv_stock_main = TransferItem::where('from_branch_id', $userBranchId)->where('product_id', $product->id)
                        ->sum('main_qty');
                    $inv_total_sub = TransferItem::where('from_branch_id', $userBranchId)->where('product_id', $product->id)
                        ->sum('sub_qty');
                }
                //return

                $inv_total_main = (float)($inv_stock_main * $product->unit->related_value);
                $inv_total_stock = (float)($inv_total_main + $inv_total_sub);
                $total_stock = $inv_total_stock;
                $check = $total_stock / $product->unit->related_value;
                if (is_integer($check)) {
                    $data['stock_qty'] = $check . ' ' . $product->unit->name . ' 0 ' . $product->unit->related_unit->name;
                } else {
                    $main_value = floor($check) * $product->unit->related_value;
                    $sub_value = $total_stock - $main_value;
                    $data['stock_qty'] = floor($check) . ' ' . $product->unit->name . ' ' . $sub_value . ' ' . $product->unit->related_unit->name;
                }
            }
            return $data['stock_qty'];
        }
    }
}

// transfer receive quantity
if (!function_exists('stock_receive_qty')) {
    function stock_receive_qty($product)
    {
        if ($product->is_service == 0) {

            $userBranchId = auth()->check() && auth()->user() ? auth()->user()->branch_id : 2;
            $filterBranchId = session('branch_filter_id', $userBranchId);

            if ($product->unit->related_unit  == null) {
                if ($userBranchId == 1) {
                    if ($filterBranchId) {
                        $transfer_stock = TransferItem::where('status', 1)->where('to_branch_id', $filterBranchId)->where('product_id', $product->id)
                            ->sum('main_qty');
                    } else {
                        $transfer_stock = TransferItem::where('status', 1)->where('product_id', $product->id)
                            ->sum('main_qty');
                    }
                } else {
                    $transfer_stock = TransferItem::where('status', 1)->where('to_branch_id', $userBranchId)->where('product_id', $product->id)
                        ->sum('main_qty');
                }
                $total_stock = $transfer_stock;
                $data['stock_qty'] = $total_stock . ' ' . $product->unit->name;
            } else {
                if ($userBranchId == 1) {
                    if ($filterBranchId) {
                        $inv_stock_main = TransferItem::where('status', 1)->where('to_branch_id', $filterBranchId)->where('product_id', $product->id)
                            ->sum('main_qty');
                        $inv_total_sub = TransferItem::where('status', 1)->where('to_branch_id', $filterBranchId)->where('product_id', $product->id)
                            ->sum('sub_qty');
                    } else {
                        $inv_stock_main = TransferItem::where('status', 1)->where('product_id', $product->id)
                            ->sum('main_qty');
                        $inv_total_sub = TransferItem::where('status', 1)->where('product_id', $product->id)
                            ->sum('sub_qty');
                    }
                } else {
                    $inv_stock_main = TransferItem::where('status', 1)->where('to_branch_id', $userBranchId)->where('product_id', $product->id)
                        ->sum('main_qty');
                    $inv_total_sub = TransferItem::where('status', 1)->where('to_branch_id', $userBranchId)->where('product_id', $product->id)
                        ->sum('sub_qty');
                }
                //return

                $inv_total_main = (float)($inv_stock_main * $product->unit->related_value);
                $inv_total_stock = (float)($inv_total_main + $inv_total_sub);
                $total_stock = $inv_total_stock;
                $check = $total_stock / $product->unit->related_value;
                if (is_integer($check)) {
                    $data['stock_qty'] = $check . ' ' . $product->unit->name . ' 0 ' . $product->unit->related_unit->name;
                } else {
                    $main_value = floor($check) * $product->unit->related_value;
                    $sub_value = $total_stock - $main_value;
                    $data['stock_qty'] = floor($check) . ' ' . $product->unit->name . ' ' . $sub_value . ' ' . $product->unit->related_unit->name;
                }
            }
            return $data['stock_qty'];
        }
    }
}

//damaged_qty
if (!function_exists('damaged_qty')) {
    function damaged_qty($product)
    {
        if ($product->is_service == 0) {

            $userBranchId = auth()->check() && auth()->user() ? auth()->user()->branch_id : 2;
            $filterBranchId = session('branch_filter_id', $userBranchId);

            if ($product->unit->related_unit  == null) {

                if ($userBranchId == 1) {
                    if ($filterBranchId) {
                        $damage_stock = DamageItem::where('branch_id', $filterBranchId)->where('product_id', $product->id)
                            ->sum('main_qty');
                    } else {
                        $damage_stock = DamageItem::where('product_id', $product->id)
                            ->sum('main_qty');
                    }
                } else {
                    $damage_stock = DamageItem::where('branch_id', $userBranchId)->where('product_id', $product->id)
                        ->sum('main_qty');
                }


                $total_stock = $damage_stock;
                $data['stock_qty'] = $total_stock . ' ' . $product->unit->name;
            } else {

                if ($userBranchId == 1) {
                    if ($filterBranchId) {
                        $damage_stock_main = DamageItem::where('branch_id', $filterBranchId)->where('product_id', $product->id)
                            ->sum('main_qty');
                        $inv_total_sub = DamageItem::where('branch_id', $filterBranchId)->where('product_id', $product->id)
                            ->sum('sub_qty');
                    } else {
                        $damage_stock_main = DamageItem::where('product_id', $product->id)
                            ->sum('main_qty');
                        $inv_total_sub = DamageItem::where('product_id', $product->id)
                            ->sum('sub_qty');
                    }
                } else {
                    $damage_stock_main = DamageItem::where('branch_id', $userBranchId)->where('product_id', $product->id)
                        ->sum('main_qty');
                    $inv_total_sub = DamageItem::where('branch_id', $userBranchId)->where('product_id', $product->id)
                        ->sum('sub_qty');
                }

                $inv_total_main = (float)($damage_stock_main * $product->unit->related_value);
                $inv_total_stock = (float)($inv_total_main + $inv_total_sub);
                $total_stock = $inv_total_stock;
                $check = $total_stock / $product->unit->related_value;
                if (is_integer($check)) {
                    $data['stock_qty'] = $check . ' ' . $product->unit->name . ' 0 ' . $product->unit->related_unit->name;
                } else {
                    $main_value = floor($check) * $product->unit->related_value;
                    $sub_value = $total_stock - $main_value;
                    $data['stock_qty'] = floor($check) . ' ' . $product->unit->name . ' ' . $sub_value . ' ' . $product->unit->related_unit->name;
                }
            }
            return $data['stock_qty'];
        }
    }
}
if (!function_exists('adjust_in')) {
    function adjust_in($product)
    {
        if ($product->is_service == 0) {

            $userBranchId = auth()->check() && auth()->user() ? auth()->user()->branch_id : 2;
            $filterBranchId = session('branch_filter_id', $userBranchId);

            // Stock query builder
            $query = AdjustStockItem::where('product_id', $product->id)
                ->where('stock_status', 1); // ✅ শুধু stock_status=1

            // Branch filter
            if ($userBranchId != 1) {
                $query->where('branch_id', $userBranchId);
            } elseif ($filterBranchId) {
                $query->where('branch_id', $filterBranchId);
            }

            if ($product->unit->related_unit == null) {
                // Sub unit নেই → normal
                $total_stock = $query->sum('main_qty');
                $data['stock_qty'] = $total_stock . ' ' . $product->unit->name;
            } else {
                // Sub unit আছে → main + sub convert
                $damage_stock_main = $query->sum('main_qty');
                $damage_stock_sub = $query->sum('sub_qty');

                $total_main_qty = $damage_stock_main * $product->unit->related_value;
                $total_qty = $total_main_qty + $damage_stock_sub;

                $check = $total_qty / $product->unit->related_value;

                if (is_integer($check)) {
                    $data['stock_qty'] = $check . ' ' . $product->unit->name . ' 0 ' . $product->unit->related_unit->name;
                } else {
                    $main_value = floor($check) * $product->unit->related_value;
                    $sub_value = $total_qty - $main_value;
                    $data['stock_qty'] = floor($check) . ' ' . $product->unit->name . ' ' . $sub_value . ' ' . $product->unit->related_unit->name;
                }
            }

            return $data['stock_qty'];
        }
    }
}

if (!function_exists('adjust_out')) {
    function adjust_out($product)
    {
        if ($product->is_service == 0) {

            $userBranchId = auth()->check() && auth()->user() ? auth()->user()->branch_id : 2;
            $filterBranchId = session('branch_filter_id', $userBranchId);

            // Stock query builder
            $query = AdjustStockItem::where('product_id', $product->id)
                ->where('stock_status', 0); // ✅ শুধু stock_status=1

            // Branch filter
            if ($userBranchId != 1) {
                $query->where('branch_id', $userBranchId);
            } elseif ($filterBranchId) {
                $query->where('branch_id', $filterBranchId);
            }

            if ($product->unit->related_unit == null) {
                // Sub unit নেই → normal
                $total_stock_out = $query->sum('main_qty');
                $data['stock_qty'] = $total_stock_out . ' ' . $product->unit->name;
            } else {
                // Sub unit আছে → main + sub convert
                $total_main = $query->sum('main_qty') * $product->unit->related_value;
                $total_sub = $query->sum('sub_qty');
                $total_qty = $total_main + $total_sub;

                $check = $total_qty / $product->unit->related_value;

                if (is_integer($check)) {
                    $data['stock_qty'] = $check . ' ' . $product->unit->name . ' 0 ' . $product->unit->related_unit->name;
                } else {
                    $main_value = floor($check) * $product->unit->related_value;
                    $sub_value = $total_qty - $main_value;
                    $data['stock_qty'] = floor($check) . ' ' . $product->unit->name . ' ' . $sub_value . ' ' . $product->unit->related_unit->name;
                }
            }

            return $data['stock_qty'];
        }
    }
}

//purchased_qty
if (!function_exists('purchased_qty')) {
    function purchased_qty($product)
    {
        if ($product->is_service == 0) {

            $userBranchId = auth()->user()?->branch_id ?? 1;
            $filterBranchId = session('branch_filter_id', $userBranchId);

            if (!$product->unit || $product->unit->related_unit == null) {
                if ($userBranchId == 1) {
                    if ($filterBranchId) {
                        $pur_stock = PurchaseItem::with('purchase')
                            ->where('branch_id', $filterBranchId)
                            ->where('product_id', $product->id)
                            ->sum('main_qty');
                        $total_stock = (float)($pur_stock);
                        $data['stock_qty'] = $total_stock . ' ' . ($product->unit->name ?? 'Pcs');
                    } else {
                        $pur_stock = PurchaseItem::with('purchase')
                            ->where('product_id', $product->id)
                            ->sum('main_qty');
                        $total_stock = (float)($pur_stock);
                        $data['stock_qty'] = $total_stock . ' ' . ($product->unit->name ?? 'Pcs');
                    }
                } else {
                    $pur_stock = PurchaseItem::with('purchase')
                        ->where('branch_id', $userBranchId)
                        ->where('product_id', $product->id)
                        ->sum('main_qty');
                    $total_stock = (float)($pur_stock);
                    $data['stock_qty'] = $total_stock . ' ' . ($product->unit->name ?? 'Pcs');
                }
            } else {
                if ($userBranchId == 1) {
                    if ($filterBranchId) {
                        $pur_stock_main = PurchaseItem::with('purchase')
                            ->where('branch_id', $filterBranchId)
                            ->where('product_id', $product->id)
                            ->sum('main_qty');
                        $pur_stock_sub = PurchaseItem::with('purchase')
                            ->where('branch_id', $filterBranchId)
                            ->where('product_id', $product->id)
                            ->sum('sub_qty');
                    } else {
                        $pur_stock_main = PurchaseItem::with('purchase')
                            ->where('product_id', $product->id)
                            ->sum('main_qty');
                        $pur_stock_sub = PurchaseItem::with('purchase')
                            ->where('product_id', $product->id)
                            ->sum('sub_qty');
                    }
                } else {
                    $pur_stock_main = PurchaseItem::with('purchase')
                        ->where('branch_id', $userBranchId)
                        ->where('product_id', $product->id)
                        ->sum('main_qty');
                    $pur_stock_sub = PurchaseItem::with('purchase')
                        ->where('branch_id', $userBranchId)
                        ->where('product_id', $product->id)
                        ->sum('sub_qty');
                }

                $main_pro =  $pur_stock_main;
                $pur_total_main = (float)($main_pro * $product->unit->related_value);

                $pur_total_stock = (float)($pur_total_main  + $pur_stock_sub);
                $total_stock = $pur_total_stock;
                $check = $total_stock / $product->unit->related_value;
                if (is_integer($check)) {
                    $data['stock_qty'] = $check . ' ' . $product->unit->name . ' 0 ' . $product->unit->related_unit->name;
                } else {
                    $main_value = floor($check) * $product->unit->related_value;
                    $sub_value = $total_stock - $main_value;
                    $data['stock_qty'] = floor($check) . ' ' . $product->unit->name . ' ' . $sub_value . ' ' . $product->unit->related_unit->name;
                }
            }
            return $data['stock_qty'];
        }
        // if ($product->is_service == 0) {
        //     if ($product->unit->related_unit  == null) {
        //         $pur_stock = PurchaseItem::with('purchase')
        //             ->where('product_id', $product->id)
        //             ->sum('main_qty');
        //         // $open_pro_stock = Product::where('id', $product->id)->first()->main_qty;
        //         $total_stock = $pur_stock;
        //         $data['stock_qty'] = $total_stock . ' ' . $product->unit->name;
        //     } else {
        //         //purchase
        //         $pur_stock_main = PurchaseItem::with('purchase')
        //             ->where('product_id', $product->id)
        //             ->sum('main_qty');
        //         // $open_main_pro_stock = Product::where('id', $product->id)->first()->main_qty;
        //         $main_pro =  $pur_stock_main;
        //         $pur_total_main = (float)($main_pro * $product->unit->related_value);
        //         $pur_stock_sub = PurchaseItem::with('purchase')
        //             ->where('product_id', $product->id)
        //             ->sum('sub_qty');
        //         // $open_main_pro_stock = Product::where('id', $product->id)->first()->sub_qty;
        //         $pur_total_stock = (float)($pur_total_main  + $pur_stock_sub);
        //         $total_stock = $pur_total_stock;
        //         $check = $total_stock / $product->unit->related_value;
        //         if (is_integer($check)) {
        //             $data['stock_qty'] = $check . ' ' . $product->unit->name . ' 0 ' . $product->unit->related_unit->name;
        //         } else {
        //             $main_value = floor($check) * $product->unit->related_value;
        //             $sub_value = $total_stock - $main_value;
        //             $data['stock_qty'] = floor($check) . ' ' . $product->unit->name . ' ' . $sub_value . ' ' . $product->unit->related_unit->name;
        //         }
        //     }
        //     return $data['stock_qty'];
        // }
    }
}

//used product purchased_qty
if (!function_exists('used_purchased_qty')) {
    function used_purchased_qty($product)
    {
        if ($product->unit->related_unit  == null) {
            $pur_stock = UsedPurchaseItem::where('product_id', $product->id)
                ->sum('main_qty');
            $total_stock = $pur_stock;
            $data['stock_qty'] = $total_stock . ' ' . $product->unit->name;
        } else {
            $pur_stock_main = UsedPurchaseItem::where('product_id', $product->id)
                ->sum('main_qty');
            $main_pro =  $pur_stock_main;
            $pur_total_main = (float)($main_pro * $product->unit->related_value);
            $pur_stock_sub = UsedPurchaseItem::where('product_id', $product->id)
                ->sum('sub_qty');
            $pur_total_stock = (float)($pur_total_main  + $pur_stock_sub);
            $total_stock = $pur_total_stock;
            $check = $total_stock / $product->unit->related_value;
            if (is_integer($check)) {
                $data['stock_qty'] = $check . ' ' . $product->unit->name . ' 0 ' . $product->unit->related_unit->name;
            } else {
                $main_value = floor($check) * $product->unit->related_value;
                $sub_value = $total_stock - $main_value;
                $data['stock_qty'] = floor($check) . ' ' . $product->unit->name . ' ' . $sub_value . ' ' . $product->unit->related_unit->name;
            }
        }
        return $data['stock_qty'];
    }
}

if (!function_exists('product_stock')) {
    function product_stock($product)
    {
        if (!$product || $product->is_service == 1) {
            return 'Service Product';
        }

        $fakeStock = product_fake_stock_val($product);
        $factor = ($product->unit && $product->unit->related_value) ? (float)$product->unit->related_value : 1;

        // Case 1: No sub-unit (just unit)
        if (!$product->unit || $product->unit->related_unit == null) {
            return (float) $fakeStock . ' ' . ($product->unit->name ?? 'pcs');
        }

        // Case 2: Has sub-unit
        $main_qty = floor($fakeStock / $factor);
        $sub_qty  = fmod($fakeStock, $factor);

        if ($sub_qty == 0) {
            return $main_qty . ' ' . $product->unit->name;
        } else {
            return $main_qty . ' ' . $product->unit->name . ' ' .
                $sub_qty . ' ' . $product->unit->related_unit->name;
        }
    }
}

if (!function_exists('sync_product_purchase_stock')) {
    function sync_product_purchase_stock($product, $branchId = null)
    {
        if (!$product || (int) ($product->is_service ?? 0) === 1) {
            return 0.0;
        }

        $factor = ($product->unit && $product->unit->related_unit && $product->unit->related_value > 0)
            ? (float) $product->unit->related_value
            : 1.0;

        // Calculate expected stock in main unit using the exact ledger functions used in Product Stock Report
        $purchase = (float) purchased_qty($product);
        $sale     = (float) invoiced_qty($product);
        $pur_ret  = (float) return_pur_qty($product);
        $damage   = (float) damaged_qty($product);
        $adj_in   = (float) adjust_in($product);
        $adj_out  = (float) adjust_out($product);

        $expectedMainStock = max(0.0, $purchase - $sale - $pur_ret - $damage + $adj_in - $adj_out);
        $expectedBaseStock = $expectedMainStock * $factor;

        $purQuery = PurchaseItem::where('product_id', $product->id)
            ->orderBy('date', 'desc')
            ->orderBy('id', 'desc');

        if ($branchId) {
            $branchPurItems = (clone $purQuery)->where('branch_id', $branchId)->get();
            $purItems = $branchPurItems->isNotEmpty() ? $branchPurItems : $purQuery->get();
        } else {
            $purItems = $purQuery->get();
        }

        if ($purItems->isNotEmpty()) {
            $currentStockSum = (float) $purItems->sum('stock_qty');
            $hasNegativeBatch = $purItems->contains(fn($p) => (float) $p->stock_qty < 0);

            if (abs($currentStockSum - $expectedBaseStock) > 0.001 || $hasNegativeBatch) {
                $remaining = $expectedBaseStock;
                foreach ($purItems as $idx => $pItem) {
                    $batchCapacity = max(0.0, ((float) $pItem->main_qty * $factor) + (float) ($pItem->sub_qty ?? 0));
                    if ($idx === 0 && $remaining > $batchCapacity) {
                        $alloc = $remaining;
                    } else {
                        $alloc = min($remaining, $batchCapacity);
                    }
                    $remaining = max(0.0, $remaining - $alloc);
                    if (abs((float) $pItem->stock_qty - $alloc) > 0.001) {
                        $pItem->stock_qty = $alloc;
                        $pItem->saveQuietly();
                    }
                }
            }
        }

        return $expectedBaseStock;
    }
}

if (!function_exists('product_fake_stock_val')) {
    function product_fake_stock_val($product, $branchId = null)
    {
        if (!$product || $product->is_service == 1) {
            return 0;
        }

        if ($branchId === null) {
            if (auth()->check() && auth()->user()) {
                $userBranchId   = auth()->user()->branch_id;
                $filterBranchId = session('branch_filter_id', null);
                if ($userBranchId == 1) {
                    $branchId = $filterBranchId;
                } else {
                    $branchId = $userBranchId;
                }
            } else {
                $branchId = null;
            }
        }

        $expectedBaseStock = sync_product_purchase_stock($product, $branchId);

        $query = PurchaseItem::where('product_id', $product->id);
        if ($branchId) {
            $query->where('branch_id', $branchId);
        }
        $actualStock = (float) $query->sum('stock_qty');
        if ($actualStock <= 0 && $expectedBaseStock > 0) {
            $actualStock = (float) PurchaseItem::where('product_id', $product->id)->sum('stock_qty');
            if ($actualStock <= 0) {
                $actualStock = $expectedBaseStock;
            }
        }

        $invQuery = InvoiceItem::whereHas('invoice', function($iq) {
            apply_active_invoice_stock_filter($iq);
        })->where(function($iq2) {
            $iq2->whereNull('is_return')->orWhere('is_return', '!=', 1);
        })->where('product_id', $product->id);
        $retQuery = ReturnItem::with('return.invoice')->where('product_id', $product->id);
        if ($branchId) {
            if ((int)$branchId === 2) {
                $invQuery->where(function($q) {
                    $q->whereIn('branch_id', [2, 1, 0])
                      ->orWhereNull('branch_id');
                })->whereHas('invoice', function($iq) {
                    $iq->where(function($biq) {
                        $biq->whereIn('branch_id', [2, 1, 0])
                            ->orWhereNull('branch_id');
                    });
                });
            } else {
                $invQuery->where('branch_id', $branchId);
            }
            $retQuery->where('branch_id', $branchId);
        }

        $factor = ($product->unit && $product->unit->related_value) ? (float)$product->unit->related_value : 1;

        $allInvoices = $invQuery->get();
        $actualInvoiced = $allInvoices->sum(function ($item) use ($factor) {
            $remMain = ((float)($item->rtn_main ?? 0) > 0)
                ? max(0.0, (float)($item->main_qty ?? 0) - (float)$item->rtn_main)
                : (float)($item->actual_main ?? $item->main_qty ?? 0);
            $remSub = ((float)($item->rtn_sub ?? 0) > 0)
                ? max(0.0, (float)($item->sub_qty ?? 0) - (float)$item->rtn_sub)
                : (float)($item->actual_sub ?? $item->sub_qty ?? 0);
            return ($remMain * $factor) + $remSub;
        });

        $fakeInvoices = InvoiceItem::filterByFakeSale($allInvoices);
        $fakeInvoiced = $fakeInvoices->sum(function ($item) use ($factor) {
            $remMain = ((float)($item->rtn_main ?? 0) > 0)
                ? max(0.0, (float)($item->main_qty ?? 0) - (float)$item->rtn_main)
                : (float)($item->actual_main ?? $item->main_qty ?? 0);
            $remSub = ((float)($item->rtn_sub ?? 0) > 0)
                ? max(0.0, (float)($item->sub_qty ?? 0) - (float)$item->rtn_sub)
                : (float)($item->actual_sub ?? $item->sub_qty ?? 0);
            return ($remMain * $factor) + $remSub;
        });

        $allReturns = $retQuery->get();
        $actualReturned = $allReturns->sum(function ($item) use ($factor) {
            return ($item->main_qty * $factor) + ($item->sub_qty ?? 0);
        });

        $fakeReturns = ReturnItem::filterByFakeSale($allReturns);
        $fakeReturned = $fakeReturns->sum(function ($item) use ($factor) {
            return ($item->main_qty * $factor) + ($item->sub_qty ?? 0);
        });

        $fakeStock = $actualStock + ($actualInvoiced - $fakeInvoiced) - ($actualReturned - $fakeReturned);
        return (float) $fakeStock;
    }
}

// //gets stock check
// if (!function_exists('product_stock_check')) {
//     function product_stock_check($product)
//     {
//         $product = App\Models\Product::where('id', $product->id)->first();
//         if ($product->is_service == 0) {

//             $userBranchId = auth()->user()->branch_id;
//             $filterBranchId = session('branch_filter_id', auth()->user()->branch_id);

//             if ($product->unit->related_unit  == null) {
//                 if ($userBranchId == 1) {
//                     if ($filterBranchId) {
//                         $pur_stock = App\Models\PurchaseItem::with('purchase')->where('branch_id', $filterBranchId)
//                             ->where('product_id', $product->id)
//                             ->sum('stock_qty');
//                         $transfer_from_stock = TransferItem::where('from_branch_id', $filterBranchId)->where('product_id', $product->id)
//                             ->sum('main_qty');
//                         $transfer_to_stock = TransferItem::where('status', 1)->where('to_branch_id', $filterBranchId)->where('product_id', $product->id)
//                             ->sum('main_qty');
//                     } else {
//                         $pur_stock = App\Models\PurchaseItem::with('purchase')
//                             ->where('product_id', $product->id)
//                             ->sum('stock_qty');
//                         $transfer_from_stock = TransferItem::where('product_id', $product->id)
//                             ->sum('main_qty');
//                         $transfer_to_stock = TransferItem::where('status', 1)->where('product_id', $product->id)
//                             ->sum('main_qty');
//                     }
//                 } else {
//                     $pur_stock = App\Models\PurchaseItem::with('purchase')->where('branch_id', $userBranchId)
//                         ->where('product_id', $product->id)
//                         ->sum('stock_qty');
//                     $transfer_from_stock = TransferItem::where('from_branch_id', $userBranchId)->where('product_id', $product->id)
//                         ->sum('main_qty');
//                     $transfer_to_stock = TransferItem::where('status', 1)->where('to_branch_id', $userBranchId)->where('product_id', $product->id)
//                         ->sum('main_qty');
//                 }
//                 $total_stock =
//                     (float) ($pur_stock);
//                 $data['stock_qty'] = $total_stock;
//             } else {
//                 if ($userBranchId == 1) {
//                     if ($filterBranchId) {
//                         $inv_stock_main = InvoiceItem::with('invoice')
//                             ->where('branch_id', $filterBranchId)
//                             ->where('product_id', $product->id)
//                             ->sum('main_qty');
//                         $inv_total_sub = InvoiceItem::with('invoice')
//                             ->where('branch_id', $filterBranchId)
//                             ->where('product_id', $product->id)
//                             ->sum('sub_qty');
//                         $rtn_stock_main = ReturnItem::with('return')
//                             ->where('branch_id', $filterBranchId)
//                             ->where('product_id', $product->id)
//                             ->sum('main_qty');
//                         $rtn_total_sub = ReturnItem::with('return')
//                             ->where('branch_id', $filterBranchId)
//                             ->where('product_id', $product->id)
//                             ->sum('sub_qty');
//                         $rtn_pur_main = ReturnPurchaseItem::where('product_id', $product->id)
//                             ->where('branch_id', $filterBranchId)
//                             ->sum('main_qty');
//                         $rtn_pur_total_sub = ReturnPurchaseItem::where('product_id', $product->id)
//                             ->where('branch_id', $filterBranchId)
//                             ->sum('sub_qty');
//                         $damage_stock_main = DamageItem::where('product_id', $product->id)
//                             ->where('branch_id', $filterBranchId)
//                             ->sum('main_qty');
//                         $damage_total_sub = DamageItem::where('product_id', $product->id)
//                             ->where('branch_id', $filterBranchId)
//                             ->sum('sub_qty');
//                         $pur_stock_main = PurchaseItem::with('purchase')
//                             ->where('branch_id', $filterBranchId)
//                             ->where('product_id', $product->id)
//                             ->sum('main_qty');
//                         $pur_stock_sub = PurchaseItem::with('purchase')
//                             ->where('branch_id', $filterBranchId)
//                             ->where('product_id', $product->id)
//                             ->sum('sub_qty');
//                         //transfer 
//                         $transfer_from_main = TransferItem::where('from_branch_id', $filterBranchId)->where('product_id', $product->id)
//                             ->sum('main_qty');
//                         $transfer_from_sub = TransferItem::where('from_branch_id', $filterBranchId)->where('product_id', $product->id)
//                             ->sum('sub_qty');
//                         //transfer receive
//                         $transfer_to_main = TransferItem::where('status', 1)->where('to_branch_id', $filterBranchId)->where('product_id', $product->id)
//                             ->sum('main_qty');
//                         $transfer_to_sub = TransferItem::where('status', 1)->where('to_branch_id', $filterBranchId)->where('product_id', $product->id)
//                             ->sum('sub_qty');
//                         // $transfer_return_to_main = TransferItem::where('status', 2)->where('from_branch_id', $filterBranchId)->where('product_id', $product->id)
//                         //     ->sum('main_qty');
//                         // $transfer_return_to_sub = TransferItem::where('status', 2)->where('from_branch_id', $filterBranchId)->where('product_id', $product->id)
//                         //     ->sum('sub_qty');
//                     } else {
//                         $inv_stock_main = InvoiceItem::with('invoice')
//                             ->where('product_id', $product->id)
//                             ->sum('main_qty');
//                         $inv_total_sub = InvoiceItem::with('invoice')
//                             ->where('product_id', $product->id)
//                             ->sum('sub_qty');
//                         $rtn_stock_main = ReturnItem::with('return')
//                             ->where('product_id', $product->id)
//                             ->sum('main_qty');
//                         $rtn_total_sub = ReturnItem::with('return')
//                             ->where('product_id', $product->id)
//                             ->sum('sub_qty');
//                         $rtn_pur_main = ReturnPurchaseItem::where('product_id', $product->id)
//                             ->sum('main_qty');
//                         $rtn_pur_total_sub = ReturnPurchaseItem::where('product_id', $product->id)
//                             ->sum('sub_qty');
//                         $damage_stock_main = DamageItem::where('product_id', $product->id)
//                             ->sum('main_qty');
//                         $damage_total_sub = DamageItem::where('product_id', $product->id)
//                             ->sum('sub_qty');
//                         $pur_stock_main = PurchaseItem::with('purchase')
//                             ->where('product_id', $product->id)
//                             ->sum('main_qty');
//                         $pur_stock_sub = PurchaseItem::with('purchase')
//                             ->where('product_id', $product->id)
//                             ->sum('sub_qty');
//                         //transfer 
//                         $transfer_from_main = TransferItem::where('status', 1)->where('product_id', $product->id)
//                             ->sum('main_qty');
//                         $transfer_from_sub = TransferItem::where('status', 1)->where('product_id', $product->id)
//                             ->sum('sub_qty');
//                         //transfer receive
//                         $transfer_to_main = TransferItem::where('status', 1)->where('product_id', $product->id)
//                             ->sum('main_qty');
//                         $transfer_to_sub = TransferItem::where('status', 1)->where('product_id', $product->id)
//                             ->sum('sub_qty');
//                     }
//                 } else {
//                     $inv_stock_main = InvoiceItem::with('invoice')
//                         ->where('branch_id', $userBranchId)
//                         ->where('product_id', $product->id)
//                         ->sum('main_qty');
//                     $inv_total_sub = InvoiceItem::with('invoice')
//                         ->where('branch_id', $userBranchId)
//                         ->where('product_id', $product->id)
//                         ->sum('sub_qty');
//                     $rtn_stock_main = ReturnItem::with('return')
//                         ->where('branch_id', $userBranchId)
//                         ->where('product_id', $product->id)
//                         ->sum('main_qty');
//                     $rtn_total_sub = ReturnItem::with('return')
//                         ->where('branch_id', $userBranchId)
//                         ->where('product_id', $product->id)
//                         ->sum('sub_qty');
//                     $rtn_pur_main = ReturnPurchaseItem::where('product_id', $product->id)
//                         ->where('branch_id', $userBranchId)
//                         ->sum('main_qty');
//                     $rtn_pur_total_sub = ReturnPurchaseItem::where('product_id', $product->id)
//                         ->where('branch_id', $userBranchId)
//                         ->sum('sub_qty');
//                     $damage_stock_main = DamageItem::where('product_id', $product->id)
//                         ->where('branch_id', $userBranchId)
//                         ->sum('main_qty');
//                     $damage_total_sub = DamageItem::where('product_id', $product->id)
//                         ->where('branch_id', $userBranchId)
//                         ->sum('sub_qty');
//                     $pur_stock_main = PurchaseItem::with('purchase')
//                         ->where('branch_id', $userBranchId)
//                         ->where('product_id', $product->id)
//                         ->sum('main_qty');
//                     $pur_stock_sub = PurchaseItem::with('purchase')
//                         ->where('branch_id', $userBranchId)
//                         ->where('product_id', $product->id)
//                         ->sum('sub_qty');
//                     //transfer 
//                     //transfer return
//                     // $transfer_return_to_main = TransferItem::where('status', 2)->where('from_branch_id', $userBranchId)->where('product_id', $product->id)
//                     //     ->sum('main_qty');
//                     // $transfer_return_to_sub = TransferItem::where('status', 2)->where('from_branch_id', $userBranchId)->where('product_id', $product->id)
//                     //     ->sum('sub_qty');
//                 }
//                 //invoice
//                 $inv_total_main = (float)($inv_stock_main * $product->unit->related_value);
//                 $inv_total_stock = (float)($inv_total_main + $inv_total_sub);
//                 //return sale
//                 $rtn_total_main = (float)($rtn_stock_main * $product->unit->related_value);
//                 $rtn_total_stock = (float)($rtn_total_main + $rtn_total_sub);
//                 //return purchase
//                 $rtn_pur_total_main = (float)($rtn_pur_main * $product->unit->related_value);
//                 $rtn_total_pur = (float)($rtn_pur_total_main + $rtn_pur_total_sub);
//                 //damage
//                 $damage_total_main = (float)($damage_stock_main * $product->unit->related_value);
//                 $damage_total_stock = (float)($damage_total_main + $damage_total_sub);
//                 //transfer
//                 //transfer return
//                 // $transfer_return_to_main = (float)($transfer_return_to_main * $product->unit->related_value);
//                 // $transfer_return_total_stock = (float)($transfer_return_to_main + $transfer_return_to_sub);

//                 // $transfer_stock = StockTransferItem::where('product_id', $product->id)
//                 //     ->sum('main_qty');
//                 // $transfer_stock_sub = StockTransferItem::where('product_id', $product->id)
//                 //     ->sum('sub_qty');

//                 // $trans_total_stock = (float)($transfer_stock + $transfer_stock_sub);
//                 //purchase
//                 $main_pro =  $pur_stock_main;
//                 $pur_total_main = (float)($main_pro * $product->unit->related_value);
//                 // $open_main_pro_stock = Product::where('id', $product->id)->first()->sub_qty;
//                 $pur_total_stock = (float)($pur_total_main  + $pur_stock_sub + $rtn_total_stock);
//                 $total_stock = $pur_total_stock - ($inv_total_stock + $damage_total_stock + $rtn_total_pur);

//                 $check = $total_stock / $product->unit->related_value;
//                 if (is_integer($check)) {
//                     $data['stock_qty'] = $check . ' ' . $product->unit->name . ' 0 ' . $product->unit->related_unit->name;
//                 } else {
//                     $main_value = floor($check) * $product->unit->related_value;
//                     $sub_value = $total_stock - $main_value;
//                     $data['stock_qty'] = floor($check) . ' ' . $product->unit->name . ' ' . $sub_value . ' ' . $product->unit->related_unit->name;
//                 }
//             }

//             return $data['stock_qty'];
//         }
//     }
// }

// gets stock check
if (!function_exists('product_stock_check')) {
    function product_stock_check($product)
    {
        if (!$product) {
            return '0 pcs';
        }

        // যদি service product হয়, তাহলে সরাসরি 0 বা 'Service Product' রিটার্ন
        if ($product->is_service == 1) {
            return 'Service Product';
        }

        sync_product_purchase_stock($product);

        $userBranchId   = auth()->check() && auth()->user() ? auth()->user()->branch_id : 2;
        $filterBranchId = session('branch_filter_id', null);

        // --- স্টক কুয়েরি ---
        $query = App\Models\PurchaseItem::where('product_id', $product->id);

        if ($userBranchId == 1) {
            if ($filterBranchId && $filterBranchId != 1) {
                $query->where('branch_id', $filterBranchId);
            }
        } else {
            $query->where('branch_id', $userBranchId);
        }

        $totalStock = $query->sum('stock_qty'); // সবসময় stock_qty থেকে আসবে

        // --- Case 1: Sub-unit নাই ---
        if (!$product->unit || $product->unit->related_unit == null) {
            return $totalStock . ' ' . ($product->unit->name ?? 'pcs');
        }

        // --- Case 2: Sub-unit আছে ---
        $factor = $product->unit->related_value; // যেমন 1kg = 1000gm

        $main_qty = floor($totalStock / $factor);
        $sub_qty  = $totalStock % $factor;

        if ($sub_qty == 0) {
            return $main_qty . ' ' . $product->unit->name;
        } else {
            return $main_qty . ' ' . $product->unit->name . ' ' .
                $sub_qty . ' ' . $product->unit->related_unit->name;
        }
    }
}

if (!function_exists('product_stock_check_sub')) {
    function product_stock_check_sub($product)
    {
        $product = App\Models\Product::where('id', $product->id)->first();
        if ($product->is_service == 0) {

            $userBranchId   = auth()->check() && auth()->user() ? auth()->user()->branch_id : 2;
            $filterBranchId = session('branch_filter_id', null);

            // যদি sub unit না থাকে → normal হিসাব
            if ($product->unit->related_unit  == null) {
                if ($userBranchId == 1) {
                    if ($filterBranchId && $filterBranchId != 1) {
                        $pur_stock = App\Models\PurchaseItem::with('purchase')
                            ->where('branch_id', $filterBranchId)
                            ->where('product_id', $product->id)
                            ->sum('stock_qty');
                        $transfer_from_stock = TransferItem::where('from_branch_id', $filterBranchId)
                            ->where('product_id', $product->id)
                            ->sum('main_qty');
                        $transfer_to_stock = TransferItem::where('status', 1)
                            ->where('to_branch_id', $filterBranchId)
                            ->where('product_id', $product->id)
                            ->sum('main_qty');
                    } else {
                        $pur_stock = App\Models\PurchaseItem::with('purchase')
                            ->where('product_id', $product->id)
                            ->sum('stock_qty');
                        $transfer_from_stock = TransferItem::where('product_id', $product->id)
                            ->sum('main_qty');
                        $transfer_to_stock = TransferItem::where('status', 1)
                            ->where('product_id', $product->id)
                            ->sum('main_qty');
                    }
                } else {
                    $pur_stock = App\Models\PurchaseItem::with('purchase')
                        ->where('branch_id', $userBranchId)
                        ->where('product_id', $product->id)
                        ->sum('stock_qty');
                    $transfer_from_stock = TransferItem::where('from_branch_id', $userBranchId)
                        ->where('product_id', $product->id)
                        ->sum('main_qty');
                    $transfer_to_stock = TransferItem::where('status', 1)
                        ->where('to_branch_id', $userBranchId)
                        ->where('product_id', $product->id)
                        ->sum('main_qty');
                }

                $total_stock = (float) ($pur_stock + $transfer_to_stock) - (float)($transfer_from_stock);
                $data['stock_qty'] = $total_stock;
            }
            // যদি sub unit থাকে → সব কিছু sub unit এ কনভার্ট হবে
            else {
                if ($userBranchId == 1) {
                    if ($filterBranchId && $filterBranchId != 1) {
                        $inv_stock_main = InvoiceItem::where('branch_id', $filterBranchId)
                            ->where('product_id', $product->id)->sum('main_qty');
                        $inv_total_sub = InvoiceItem::where('branch_id', $filterBranchId)
                            ->where('product_id', $product->id)->sum('sub_qty');
                        $rtn_stock_main = ReturnItem::where('branch_id', $filterBranchId)
                            ->where('product_id', $product->id)->sum('main_qty');
                        $rtn_total_sub = ReturnItem::where('branch_id', $filterBranchId)
                            ->where('product_id', $product->id)->sum('sub_qty');
                        $rtn_pur_main = ReturnPurchaseItem::where('branch_id', $filterBranchId)
                            ->where('product_id', $product->id)->sum('main_qty');
                        $rtn_pur_total_sub = ReturnPurchaseItem::where('branch_id', $filterBranchId)
                            ->where('product_id', $product->id)->sum('sub_qty');
                        $damage_stock_main = DamageItem::where('branch_id', $filterBranchId)
                            ->where('product_id', $product->id)->sum('main_qty');
                        $damage_total_sub = DamageItem::where('branch_id', $filterBranchId)
                            ->where('product_id', $product->id)->sum('sub_qty');
                        $pur_stock_main = PurchaseItem::where('branch_id', $filterBranchId)
                            ->where('product_id', $product->id)->sum('main_qty');
                        $pur_stock_sub = PurchaseItem::where('branch_id', $filterBranchId)
                            ->where('product_id', $product->id)->sum('sub_qty');
                        $transfer_from_main = TransferItem::where('from_branch_id', $filterBranchId)
                            ->where('product_id', $product->id)->sum('main_qty');
                        $transfer_from_sub = TransferItem::where('from_branch_id', $filterBranchId)
                            ->where('product_id', $product->id)->sum('sub_qty');
                        $transfer_to_main = TransferItem::where('status', 1)
                            ->where('to_branch_id', $filterBranchId)
                            ->where('product_id', $product->id)->sum('main_qty');
                        $transfer_to_sub = TransferItem::where('status', 1)
                            ->where('to_branch_id', $filterBranchId)
                            ->where('product_id', $product->id)->sum('sub_qty');
                        // $transfer_return_to_main = TransferItem::where('status', 2)
                        //     ->where('from_branch_id', $filterBranchId)
                        //     ->where('product_id', $product->id)->sum('main_qty');
                        // $transfer_return_to_sub = TransferItem::where('status', 2)
                        //     ->where('from_branch_id', $filterBranchId)
                        //     ->where('product_id', $product->id)->sum('sub_qty');
                    } else {
                        $inv_stock_main = InvoiceItem::where('product_id', $product->id)->sum('main_qty');
                        $inv_total_sub = InvoiceItem::where('product_id', $product->id)->sum('sub_qty');
                        $rtn_stock_main = ReturnItem::where('product_id', $product->id)->sum('main_qty');
                        $rtn_total_sub = ReturnItem::where('product_id', $product->id)->sum('sub_qty');
                        $rtn_pur_main = ReturnPurchaseItem::where('product_id', $product->id)->sum('main_qty');
                        $rtn_pur_total_sub = ReturnPurchaseItem::where('product_id', $product->id)->sum('sub_qty');
                        $damage_stock_main = DamageItem::where('product_id', $product->id)->sum('main_qty');
                        $damage_total_sub = DamageItem::where('product_id', $product->id)->sum('sub_qty');
                        $pur_stock_main = PurchaseItem::where('product_id', $product->id)->sum('main_qty');
                        $pur_stock_sub = PurchaseItem::where('product_id', $product->id)->sum('sub_qty');
                        $transfer_from_main = TransferItem::where('product_id', $product->id)->sum('main_qty');
                        $transfer_from_sub = TransferItem::where('product_id', $product->id)->sum('sub_qty');
                        $transfer_to_main = TransferItem::where('status', 1)->where('product_id', $product->id)->sum('main_qty');
                        $transfer_to_sub = TransferItem::where('status', 1)->where('product_id', $product->id)->sum('sub_qty');
                        // $transfer_return_to_main = TransferItem::where('status', 2)->where('product_id', $product->id)->sum('main_qty');
                        // $transfer_return_to_sub = TransferItem::where('status', 2)->where('product_id', $product->id)->sum('sub_qty');
                    }
                } else {
                    $inv_stock_main = InvoiceItem::where('branch_id', $userBranchId)
                        ->where('product_id', $product->id)->sum('main_qty');
                    $inv_total_sub = InvoiceItem::where('branch_id', $userBranchId)
                        ->where('product_id', $product->id)->sum('sub_qty');
                    $rtn_stock_main = ReturnItem::where('branch_id', $userBranchId)
                        ->where('product_id', $product->id)->sum('main_qty');
                    $rtn_total_sub = ReturnItem::where('branch_id', $userBranchId)
                        ->where('product_id', $product->id)->sum('sub_qty');
                    $rtn_pur_main = ReturnPurchaseItem::where('branch_id', $userBranchId)
                        ->where('product_id', $product->id)->sum('main_qty');
                    $rtn_pur_total_sub = ReturnPurchaseItem::where('branch_id', $userBranchId)
                        ->where('product_id', $product->id)->sum('sub_qty');
                    $damage_stock_main = DamageItem::where('branch_id', $userBranchId)
                        ->where('product_id', $product->id)->sum('main_qty');
                    $damage_total_sub = DamageItem::where('branch_id', $userBranchId)
                        ->where('product_id', $product->id)->sum('sub_qty');
                    $pur_stock_main = PurchaseItem::where('branch_id', $userBranchId)
                        ->where('product_id', $product->id)->sum('main_qty');
                    $pur_stock_sub = PurchaseItem::where('branch_id', $userBranchId)
                        ->where('product_id', $product->id)->sum('sub_qty');
                    $transfer_from_main = TransferItem::where('from_branch_id', $userBranchId)
                        ->where('product_id', $product->id)->sum('main_qty');
                    $transfer_from_sub = TransferItem::where('from_branch_id', $userBranchId)
                        ->where('product_id', $product->id)->sum('sub_qty');
                    $transfer_to_main = TransferItem::where('status', 1)
                        ->where('to_branch_id', $userBranchId)
                        ->where('product_id', $product->id)->sum('main_qty');
                    $transfer_to_sub = TransferItem::where('status', 1)
                        ->where('to_branch_id', $userBranchId)
                        ->where('product_id', $product->id)->sum('sub_qty');
                    // $transfer_return_to_main = TransferItem::where('status', 2)
                    //     ->where('from_branch_id', $userBranchId)
                    //     ->where('product_id', $product->id)->sum('main_qty');
                    // $transfer_return_to_sub = TransferItem::where('status', 2)
                    //     ->where('from_branch_id', $userBranchId)
                    //     ->where('product_id', $product->id)->sum('sub_qty');
                }

                // সব কিছু sub unit এ কনভার্ট
                $inv_total_stock = ($inv_stock_main * $product->unit->related_value) + $inv_total_sub;
                $rtn_total_stock = ($rtn_stock_main * $product->unit->related_value) + $rtn_total_sub;
                $rtn_total_pur   = ($rtn_pur_main * $product->unit->related_value) + $rtn_pur_total_sub;
                $damage_total_stock = ($damage_stock_main * $product->unit->related_value) + $damage_total_sub;
                $transfer_total_stock = ($transfer_from_main * $product->unit->related_value) + $transfer_from_sub;
                $transfer_receive_total_stock = ($transfer_to_main * $product->unit->related_value) + $transfer_to_sub;
                // $transfer_return_total_stock = ($transfer_return_to_main * $product->unit->related_value) + $transfer_return_to_sub;

                $pur_total_stock = ($pur_stock_main * $product->unit->related_value) + $pur_stock_sub + $rtn_total_stock + $transfer_receive_total_stock;

                $total_stock = $pur_total_stock - ($inv_total_stock + $damage_total_stock + $rtn_total_pur + $transfer_total_stock);

                // Final → শুধু sub unit এ রিটার্ন
                $data['stock_qty'] = $total_stock . ' ' . $product->unit->related_unit->name;
            }

            return $data['stock_qty'];
        }
    }
}

//gets stock check
if (!function_exists('used_product_stock_check')) {
    function used_product_stock_check($product)
    {
        if ($product->unit->related_unit  == null) {
            $use_stock = App\Models\UsedItem::where('product_id', $product->id)
                ->sum('main_qty');
            $buy_stock = App\Models\UsedPurchaseItem::where('product_id', $product->id)
                ->sum('main_qty');
            $total_stock = (float) ($buy_stock) - ($use_stock);
            $data['stock_qty'] = $total_stock;
        } else {
            //invoice
            $inv_stock_main = App\Models\InvoiceItem::with('invoice')
                ->where('product_id', $product->id)
                ->sum('main_qty');
            $inv_total_main = (float) ($inv_stock_main * $product->unit->related_value);
            $inv_total_sub = App\Models\InvoiceItem::with('invoice')
                ->where('product_id', $product->id)
                ->sum('sub_qty');
            $inv_total_stock = (float) ($inv_total_main + $inv_total_sub);
            //return
            $rtn_stock_main = App\Models\ReturnItem::with('return')
                ->where('product_id', $product->id)
                ->sum('main_qty');
            $rtn_total_main = (float) ($rtn_stock_main * $product->unit->related_value);
            $rtn_total_sub = App\Models\ReturnItem::with('return')
                ->where('product_id', $product->id)
                ->sum('sub_qty');
            $rtn_total_stock = (float) ($rtn_total_main + $rtn_total_sub);
            //purchase
            $pur_stock_main = App\Models\PurchaseItem::with('purchase')
                ->where('product_id', $product->id)
                ->sum('main_qty');
            // $open_main_pro_stock = App\Models\Product::where('id', $product->id)->first()
            //     ->main_qty;
            $main_pro =  $pur_stock_main;
            $pur_total_main = (float) ($main_pro * $product->unit->related_value);
            $pur_stock_sub = App\Models\PurchaseItem::with('purchase')
                ->where('product_id', $product->id)
                ->sum('sub_qty');
            // $open_main_pro_stock = App\Models\Product::where('id', $product->id)->first()
            //     ->o_sub_qty;
            $pur_total_stock =
                (float) ($pur_total_main +  $pur_stock_sub);
            $total_stock = $pur_total_stock + $rtn_total_stock - $inv_total_stock;
            $p_value = $product->purchase_price / $product->unit->related_value;
            $s_value = $product->selling_price / $product->unit->related_value;
            $purchase_price = $total_stock * $p_value;
            $selling_price = $total_stock * $s_value;
            $data['stock_qty'] = (float)($total_stock);
        }
        return $data['stock_qty'];
    }
}

// stock amount
if (!function_exists('product_stock_balance')) {
    function product_stock_balance($product)
    {
        if ($product->is_service == 0) {
            if ($product->unit->related_unit  == null) {
                $pur_stock = App\Models\PurchaseItem::with('purchase')
                    ->where('product_id', $product->id)
                    ->sum('stock_qty');
                $total_stock =
                    (float) ($pur_stock);
                $data['stock_qty'] = $total_stock;
            } else {
                $pur_stock_main = App\Models\PurchaseItem::with('purchase')
                    ->where('product_id', $product->id)
                    ->sum('stock_qty');
                $pur_total_stock =
                    (float) ($pur_stock_main);
                $total_stock = $pur_total_stock;
                $total_stock = $total_stock / $product->unit->related_value;
                $data['stock_qty'] = (float)($total_stock);
            }
            return $data['stock_qty'];
        }
    }
}

//gets current_balance
if (!function_exists('current_balance')) {
    function current_balance($bank_id)
    {
        $userBranchId = auth()->check() && auth()->user() ? auth()->user()->branch_id : 2;
        $filterBranchId = session('branch_filter_id', $userBranchId);

        if ($userBranchId == 1) {
            if ($filterBranchId) {
                $open_balance = BankAccount::where('id', $bank_id)->first()->opening_balance;
                $deposit = BankTransaction::where('branch_id', $filterBranchId)->where('trans_type', 'deposit')->where('bank_id', $bank_id)->sum('amount');
                $withdraw = BankTransaction::where('branch_id', $filterBranchId)->where('trans_type', 'withdraw')->where('bank_id', $bank_id)->sum('amount');
                $from_transfer = BankTransaction::where('branch_id', $filterBranchId)->where('trans_type', 'transfer')->where('from_bank_id', $bank_id)->sum('amount');
                $to_transfer = BankTransaction::where('branch_id', $filterBranchId)->where('trans_type', 'transfer')->where('to_bank_id', $bank_id)->sum('amount');
            } else {
                $open_balance = BankAccount::where('id', $bank_id)->first()->opening_balance;
                $deposit = BankTransaction::where('trans_type', 'deposit')->where('bank_id', $bank_id)->sum('amount');
                $withdraw = BankTransaction::where('trans_type', 'withdraw')->where('bank_id', $bank_id)->sum('amount');
                $from_transfer = BankTransaction::where('trans_type', 'transfer')->where('from_bank_id', $bank_id)->sum('amount');
                $to_transfer = BankTransaction::where('trans_type', 'transfer')->where('to_bank_id', $bank_id)->sum('amount');
            }
        } else {
            $open_balance = BankAccount::where('id', $bank_id)->first()->opening_balance;
            $deposit = BankTransaction::where('branch_id', $userBranchId)->where('trans_type', 'deposit')->where('bank_id', $bank_id)->sum('amount');
            $withdraw = BankTransaction::where('branch_id', $userBranchId)->where('trans_type', 'withdraw')->where('bank_id', $bank_id)->sum('amount');
            $from_transfer = BankTransaction::where('branch_id', $userBranchId)->where('trans_type', 'transfer')->where('from_bank_id', $bank_id)->sum('amount');
            $to_transfer = BankTransaction::where('branch_id', $userBranchId)->where('trans_type', 'transfer')->where('to_bank_id', $bank_id)->sum('amount');
        }
        $current_balance = (float)($open_balance + $to_transfer + $deposit) - (float)($withdraw + $from_transfer);
        return $current_balance;
    }
}

if (!function_exists('date_current_balance')) {
    function date_current_balance($bank_id, $date)
    {
        $open_balance = BankAccount::where('id', $bank_id)->first()->opening_balance;
        $userBranchId = auth()->check() && auth()->user() ? auth()->user()->branch_id : 2;
        $filterBranchId = session('branch_filter_id', $userBranchId);

        if ($userBranchId == 1) {
            if ($filterBranchId) {
                $deposit = BankTransaction::where('trans_type', 'deposit')->where('branch_id', $filterBranchId)->where('bank_id', $bank_id)->where('date', '=', $date)->sum('amount');
                $withdraw = BankTransaction::where('trans_type', 'withdraw')->where('branch_id', $filterBranchId)->where('bank_id', $bank_id)->where('date', '=', $date)->sum('amount');
                $from_transfer = BankTransaction::where('trans_type', 'transfer')->where('branch_id', $filterBranchId)->where('from_bank_id', $bank_id)->where('date', '=', $date)->sum('amount');
                $to_transfer = BankTransaction::where('trans_type', 'transfer')->where('branch_id', $filterBranchId)->where('to_bank_id', $bank_id)->where('date', '=', $date)->sum('amount');
            } else {
                $deposit = BankTransaction::where('trans_type', 'deposit')->where('bank_id', $bank_id)->where('date', '=', $date)->sum('amount');
                $withdraw = BankTransaction::where('trans_type', 'withdraw')->where('bank_id', $bank_id)->where('date', '=', $date)->sum('amount');
                $from_transfer = BankTransaction::where('trans_type', 'transfer')->where('from_bank_id', $bank_id)->where('date', '=', $date)->sum('amount');
                $to_transfer = BankTransaction::where('trans_type', 'transfer')->where('to_bank_id', $bank_id)->where('date', '=', $date)->sum('amount');
            }
        } else {
            $deposit = BankTransaction::where('trans_type', 'deposit')->where('branch_id', $userBranchId)->where('bank_id', $bank_id)->where('date', '=', $date)->sum('amount');
            $withdraw = BankTransaction::where('trans_type', 'withdraw')->where('branch_id', $userBranchId)->where('bank_id', $bank_id)->where('date', '=', $date)->sum('amount');
            $from_transfer = BankTransaction::where('trans_type', 'transfer')->where('branch_id', $userBranchId)->where('from_bank_id', $bank_id)->where('date', '=', $date)->sum('amount');
            $to_transfer = BankTransaction::where('trans_type', 'transfer')->where('branch_id', $userBranchId)->where('to_bank_id', $bank_id)->where('date', '=', $date)->sum('amount');
        }


        $date_current_balance = (float)($to_transfer + $deposit) - (float)($withdraw + $from_transfer);
        return $date_current_balance;
    }
}

if (!function_exists('previous_balance')) {
    function previous_balance($bank_id, $date)
    {
        $open_balance = 0;
        $open_balance = BankAccount::where('id', $bank_id)->first()->opening_balance ?? 0;
        $userBranchId = auth()->check() && auth()->user() ? auth()->user()->branch_id : 2;
        $filterBranchId = session('branch_filter_id', $userBranchId);

        if ($userBranchId == 1) {
            if ($filterBranchId) {
                $deposit = BankTransaction::where('trans_type', 'deposit')->where('branch_id', $filterBranchId)->where('bank_id', $bank_id)->where('date', '<', $date)->sum('amount');
                $withdraw = BankTransaction::where('trans_type', 'withdraw')->where('branch_id', $filterBranchId)->where('bank_id', $bank_id)->where('date', '<', $date)->sum('amount');
                $from_transfer = BankTransaction::where('trans_type', 'transfer')->where('branch_id', $filterBranchId)->where('from_bank_id', $bank_id)->where('date', '<', $date)->sum('amount');
                $to_transfer = BankTransaction::where('trans_type', 'transfer')->where('branch_id', $filterBranchId)->where('to_bank_id', $bank_id)->where('date', '<', $date)->sum('amount');
            } else {
                $deposit = BankTransaction::where('trans_type', 'deposit')->where('bank_id', $bank_id)->where('date', '<', $date)->sum('amount');
                $withdraw = BankTransaction::where('trans_type', 'withdraw')->where('bank_id', $bank_id)->where('date', '<', $date)->sum('amount');
                $from_transfer = BankTransaction::where('trans_type', 'transfer')->where('from_bank_id', $bank_id)->where('date', '<', $date)->sum('amount');
                $to_transfer = BankTransaction::where('trans_type', 'transfer')->where('to_bank_id', $bank_id)->where('date', '<', $date)->sum('amount');
            }
        } else {
            $deposit = BankTransaction::where('trans_type', 'deposit')->where('branch_id', $userBranchId)->where('bank_id', $bank_id)->where('date', '<', $date)->sum('amount');
            $withdraw = BankTransaction::where('trans_type', 'withdraw')->where('branch_id', $userBranchId)->where('bank_id', $bank_id)->where('date', '<', $date)->sum('amount');
            $from_transfer = BankTransaction::where('trans_type', 'transfer')->where('branch_id', $userBranchId)->where('from_bank_id', $bank_id)->where('date', '<', $date)->sum('amount');
            $to_transfer = BankTransaction::where('trans_type', 'transfer')->where('branch_id', $userBranchId)->where('to_bank_id', $bank_id)->where('date', '<', $date)->sum('amount');
        }
        $previous_balance = (float)($open_balance + $to_transfer + $deposit) - (float)($withdraw + $from_transfer);
        return $previous_balance;
    }
}

//gets open_balance_customer
if (!function_exists('open_balance_customer')) {
    function open_balance_customer($id, $open_receivable)
    {
        $received = App\Models\ActualPayment::with('transaction')
            ->where('account_type', 'Customer')
            ->where('wallet_type', 'Balance Adjust')
            ->where('pay_type', 'Money Received')
            ->whereHas('transaction', function ($query) use ($id) {
                $query->where('customer_id', $id);
            })
            ->sum('amount');
        $payable = App\Models\ActualPayment::with('transaction')
            ->where('account_type', 'Customer')
            ->where('wallet_type', 'Balance Adjust')
            ->where('pay_type', 'Money Payment')
            ->whereHas('transaction', function ($query) use ($id) {
                $query->where('customer_id', $id);
            })
            ->sum('amount');
        $open_balance = (float)($open_receivable + $payable) - (float)(+$received);
        return $open_balance;
    }
}

//gets current_balance_supplier
if (!function_exists('open_balance_supplier')) {
    function open_balance_supplier($id, $open_receivable, $open_payable)
    {
        $received = App\Models\ActualPayment::with('transaction')
            ->where('account_type', 'Supplier')
            ->where('wallet_type', 'Balance Adjust')
            ->where('pay_type', 'Money Received')
            ->whereHas('transaction', function ($query) use ($id) {
                $query->where('supplier_id', $id);
            })
            ->sum('amount');
        // dd($received);    
        $payable = App\Models\ActualPayment::with('transaction')
            ->where('account_type', 'Supplier')
            ->where('wallet_type', 'Balance Adjust')
            ->where('pay_type', 'Money Payment')
            ->whereHas('transaction', function ($query) use ($id) {
                $query->where('supplier_id', $id);
            })
            ->sum('amount');
        $open_balance = (float)($open_receivable + $received) - (float)($open_payable + $payable);
        return $open_balance;
    }
}

function rtn_profit($returns)
{
    $sum = 0;
    foreach ($returns as $key => $returnItem) {
        $product = Product::with('unit.related_unit')
            ->where('id', $returnItem->product_id)
            ->first();
        $purchase = PurchaseItem::where('product_id', $product->id)->first();

        if ($product->unit->related_unit == null) {
            $inv_stock = $returnItem->main_qty;
            $purchase_price = $inv_stock * $purchase?->rate;
            $selling_price = $inv_stock * $returnItem->rate;
            $profits = $selling_price - $purchase_price;
        } else {
            //return
            $inv_stock_main = $returnItem->main_qty;
            $inv_total_main = (float) ($inv_stock_main * $product->unit->related_value);
            $inv_total_sub = $returnItem->sub_qty;
            $inv_total_stock = (float) ($inv_total_main + $inv_total_sub);
            $total_stock = $inv_total_stock;
            $p_value = $purchase?->rate / $product->unit->related_value;
            $s_value = $returnItem->rate / $product->unit->related_value;
            $purchase_price = $total_stock * $p_value;
            $selling_price = $total_stock * $s_value;

            $profits = $selling_price - $purchase_price;
        }
        $sum += $profits;
    }

    return $sum;
}

function sendPromotionalSMS($contacts, $message)
{
    $url = env('SMS_API_URL');
    $apiKey = env('SMS_API_KEY');
    $senderId = env('SMS_SENDER_ID');

    $response = Http::post($url, [
        'api_key' => $apiKey,
        'type' => 'text',  // specify your content type
        'contacts' => $contacts,  // e.g., '88017xxxxxxxx+88018xxxxxxxx'
        'senderid' => $senderId,
        'purpose' => 'promotional',
        'msg' => $message,
    ]);

    return $response->json();
}

function sendSSLPromotionalSMS($contacts, $message)
{
    $url = env('SMS_API_URL');
    $apiToken = env('SMS_API_TOKEN');
    $sid = env('SMS_SID');
    $msisdn = env('SMS_MSISDN');

    $response = Http::post($url, [
        'api_token' => $apiToken,
        'sid' => $sid,
        'msisdn' => $contacts,
        'sms' => $message,
        'csms_id' => uniqid(), // unique id for each message
    ]);

    return $response->json();
}



function invoiceSMS($customer_id, $invoice_id)
{
    $customer = Customer::find($customer_id);
    $invoice = Invoice::find($invoice_id);
    if ($customer->id != 1) {
        $contacts = $customer->phone;
        $formattedDate = date_format($invoice->created_at, "d-m-Y");
        $formattedTime = date_format($invoice->created_at, 'h:i:s A');
        $paid = $invoice->total_paid;
        $message = "Dear {$customer->name}, Thanks for shopping at Civvy Square at $formattedTime on $formattedDate. Total Paid: $paid, Invoice No: $invoice->invoice_no, Details: https://civvy-square.fastitbd.com/customer/invoice/copy/$invoice->unique_id";

        sendPromotionalSMS($contacts, $message);
    }
}

function calculateUnitPriceUsingFIFO($productId, $requiredQty, $variationId = null, $branchId = null)
{
    $product = Product::find($productId);

    if ($product->is_service == 0) {
        $userBranchId = auth()->check() && auth()->user() ? auth()->user()->branch_id : 2;
        $filterBranchId = session('branch_filter_id', $userBranchId);

        // Base query for available stock
        $query = PurchaseItem::where('product_id', $productId)
            ->where('stock_qty', '>', 0)
            ->orderBy('date', 'asc')
            ->orderBy('id', 'asc');

        if ($variationId !== null && $variationId !== '') {
            $query->where('product_variation_id', $variationId);
        } else {
            $query->whereNull('product_variation_id'); // for products without variation
        }

        // Branch filter
        if ($branchId) {
            $query->where('branch_id', $branchId);
        } else {
            if ($userBranchId == 1) {
                if ($filterBranchId) {
                    $query->where('branch_id', $filterBranchId);
                }
            } else {
                $query->where('branch_id', $userBranchId);
            }
        }

        $purchaseItems = $query->get();

        // Fallback: if no rows matched the strict variation filter, use any positive-stock purchase batch for this product
        if ($purchaseItems->isEmpty()) {
            $fallbackQuery = PurchaseItem::where('product_id', $productId)
                ->where('stock_qty', '>', 0)
                ->orderBy('date', 'asc')
                ->orderBy('id', 'asc');
            if ($branchId) {
                $fallbackQuery->where('branch_id', $branchId);
            } elseif ($userBranchId != 1) {
                $fallbackQuery->where('branch_id', $userBranchId);
            } elseif ($filterBranchId) {
                $fallbackQuery->where('branch_id', $filterBranchId);
            }
            $purchaseItems = $fallbackQuery->get();
        }

        $remainingQty = $requiredQty;
        $totalCost = 0;

        if ($purchaseItems->isNotEmpty()) {
            // FIFO deduction
            foreach ($purchaseItems as $item) {
                if ($remainingQty <= 0) break;

                $availableQty = $item->stock_qty;
                $usedQty = min($remainingQty, $availableQty);

                $item->update(['stock_qty' => $availableQty - $usedQty]);

                if ($product && $product->unit && $product->unit->related_unit != null) {
                    $relatedVal = (float) ($product->unit->related_value ?: 1);
                    $totalCost += ($usedQty / $relatedVal) * $item->rate;
                } else {
                    $totalCost += $usedQty * $item->rate;
                }

                $remainingQty -= $usedQty;
            }

            // If required quantity exceeded positive stock (sale without manage stock), deduct remainder into negative on last item
            if ($remainingQty > 0) {
                $lastItem = $purchaseItems->last();
                $lastItem->update(['stock_qty' => $lastItem->stock_qty - $remainingQty]);

                if ($product && $product->unit && $product->unit->related_unit != null) {
                    $relatedVal = (float) ($product->unit->related_value ?: 1);
                    $totalCost += ($remainingQty / $relatedVal) * $lastItem->rate;
                } else {
                    $totalCost += $remainingQty * $lastItem->rate;
                }
            }
        } else {
            // No positive stock available, find latest purchase item and deduct into negative
            $lastPurchaseItemQuery = PurchaseItem::where('product_id', $productId);

            if ($variationId !== null && $variationId !== '') {
                $lastPurchaseItemQuery->where('product_variation_id', $variationId);
            } else {
                $lastPurchaseItemQuery->whereNull('product_variation_id');
            }

            if ($branchId) {
                $lastPurchaseItemQuery->where('branch_id', $branchId);
            } else {
                if ($userBranchId == 1) {
                    if ($filterBranchId) {
                        $lastPurchaseItemQuery->where('branch_id', $filterBranchId);
                    }
                } else {
                    $lastPurchaseItemQuery->where('branch_id', $userBranchId);
                }
            }

            $lastPurchaseItem = $lastPurchaseItemQuery->orderBy('id', 'desc')->first();

            if ($lastPurchaseItem) {
                $lastPurchaseItem->update(['stock_qty' => $lastPurchaseItem->stock_qty - $requiredQty]);

                if ($product->unit && $product->unit->related_unit != null) {
                    $totalCost = ($requiredQty / $product->unit->related_value) * $lastPurchaseItem->rate;
                } else {
                    $totalCost = $requiredQty * $lastPurchaseItem->rate;
                }
            } else {
                // If no purchase item exists for this branch, try finding any purchase item across branches
                $anyPi = PurchaseItem::where('product_id', $productId)->orderBy('id', 'desc')->first();
                if ($anyPi) {
                    $anyPi->update(['stock_qty' => $anyPi->stock_qty - $requiredQty]);
                    $totalCost = $requiredQty * $anyPi->rate;
                } else {
                    // Fallback rate from product purchase_price
                    $rate = (float)($product->purchase_price ?? 0);
                    PurchaseItem::create([
                        'purchase_id' => 0,
                        'product_id' => $productId,
                        'product_variation_id' => $variationId ?: null,
                        'branch_id' => $branchId ?: ($userBranchId ?: 1),
                        'rate' => $rate,
                        'quantity' => 0,
                        'stock_qty' => -$requiredQty,
                        'sub_total' => 0,
                        'date' => date('Y-m-d')
                    ]);
                    $totalCost = $requiredQty * $rate;
                }
            }
        }
    } else {
        $totalCost = 0;
    }

    return $totalCost;
}



// function calculateUnitPriceUsingFIFO($productId, $requiredQty, $variationId = null)
// {
//     $product = Product::find($productId);

//     if ($product->is_service == 0) {
//         $userBranchId = auth()->user()->branch_id;
//         $filterBranchId = session('branch_filter_id', auth()->user()->branch_id);

//         // Base query
//         $query = PurchaseItem::where('product_id', $productId)
//             ->where('stock_qty', '>', 0)
//             ->orderBy('id', 'asc');

//         if ($variationId !== null && $variationId !== '') {
//             $query->where('product_variation_id', $variationId);
//         } else {
//             $query->whereNull('product_variation_id'); // 🔹 explicitly include products without variation
//         }

//         // ✅ Branch filter
//         if ($userBranchId == 1) {
//             if ($filterBranchId) {
//                 $query->where('branch_id', $filterBranchId);
//             }
//         } else {
//             $query->where('branch_id', $userBranchId);
//         }

//         $purchaseItems = $query->get();

//         $remainingQty = $requiredQty;
//         $totalCost = 0;
//         $totalQtyConsidered = 0;

//         foreach ($purchaseItems as $item) {
//             if ($remainingQty <= 0) {
//                 break;
//             }

//             $availableQty = $item->stock_qty;
//             $usedQty = min($remainingQty, $availableQty);

//             $item->update(['stock_qty' => $availableQty - $usedQty]);

//             // 🔹 Unit-wise conversion
//             if ($product->unit->related_unit == null) {
//                 $totalCost += $usedQty * $item->rate;
//             } else {
//                 $totalCost += ($usedQty / $product->unit->related_value) * $item->rate;
//             }

//             $totalQtyConsidered += $usedQty;
//             $remainingQty -= $usedQty;
//         }
//     } else {
//         $totalCost = 0;
//     }

//     return $totalCost;
// }


function restoreToFIFO($productId, $qtyToRestore, $variationId = null, $branchId = null)
{
    $product = Product::find($productId);
    if (!$product || $product->is_service == 1) return;

    $userBranchId = auth()->check() && auth()->user() ? auth()->user()->branch_id : 2;
    $filterBranchId = session('branch_filter_id', $userBranchId);

    $effectiveBranchId = ($branchId && $branchId != 1) 
        ? $branchId 
        : (($filterBranchId && $filterBranchId != 1) 
            ? $filterBranchId 
            : (($userBranchId && $userBranchId != 1) ? $userBranchId : 2));

    // 1. Primary query: search purchase items for the target branch
    $query = PurchaseItem::where('product_id', $productId)->orderBy('id', 'desc');

    if ($variationId !== null && $variationId !== '') {
        $query->where('product_variation_id', $variationId);
    } else {
        $query->whereNull('product_variation_id');
    }

    if ($effectiveBranchId) {
        $query->where('branch_id', $effectiveBranchId);
    }

    $purchaseItems = $query->get();

    // 2. Fallback: If no purchase items found in that branch, search across ALL branches
    if ($purchaseItems->isEmpty()) {
        $fallbackQuery = PurchaseItem::where('product_id', $productId)->orderBy('id', 'desc');
        if ($variationId !== null && $variationId !== '') {
            $fallbackQuery->where('product_variation_id', $variationId);
        } else {
            $fallbackQuery->whereNull('product_variation_id');
        }
        $purchaseItems = $fallbackQuery->get();
    }

    // 3. Fallback: If still empty (e.g. variation difference), search any purchase item for this product
    if ($purchaseItems->isEmpty()) {
        $purchaseItems = PurchaseItem::where('product_id', $productId)->orderBy('id', 'desc')->get();
    }

    $remaining = (float) $qtyToRestore;

    if ($purchaseItems->isNotEmpty()) {
        foreach ($purchaseItems as $item) {
            if ($remaining <= 0) break;

            // Calculate capacity of this purchase item
            $related_value = 1.0;
            if ($product->unit) {
                $related_value = ($product->unit->related_value > 0) ? (float) $product->unit->related_value : 1.0;
            }
            $actual_sub = (float) ($item->actual_sub ?? 0);
            $actual_main = (float) ($item->actual_main ?? $item->main_qty ?? 0);
            $item_capacity = ($actual_main * $related_value) + $actual_sub;

            // Calculate how much stock can be restored to this item
            $can_restore = max(0.0, $item_capacity - (float)$item->stock_qty);
            $restore_to_this_item = min($remaining, $can_restore);

            if ($restore_to_this_item > 0) {
                $item->update(['stock_qty' => $item->stock_qty + $restore_to_this_item]);
                $remaining -= $restore_to_this_item;
            }
        }

        // If there is still remaining quantity (capacity reached on all items), add to latest item
        if ($remaining > 0) {
            $firstItem = $purchaseItems->first();
            $firstItem->update(['stock_qty' => $firstItem->stock_qty + $remaining]);
            $remaining = 0;
        }
    } else {
        // Zero purchase records exist for this product: create one so stock is restored
        $targetBranch = $effectiveBranchId ?: 2;
        $rate = (float)($product->purchase_price ?? 0);
        PurchaseItem::create([
            'purchase_id' => 0,
            'product_id' => $productId,
            'product_variation_id' => $variationId ?: null,
            'branch_id' => $targetBranch,
            'rate' => $rate,
            'main_qty' => $remaining,
            'stock_qty' => $remaining,
            'actual_main' => $remaining,
            'actual_sub' => 0,
            'actual_total' => $remaining * $rate,
            'sub_total' => $remaining * $rate,
            'date' => date('Y-m-d')
        ]);
        $remaining = 0;
    }
}

/**
 * Synchronize linked WebsiteOrder status when an invoice order status changes.
 * IMPORTANT BUSINESS RULE:
 * Automatic status updates (Courier Cancel / Partial / Return / Webhook / Sync / Dropdown)
 * MUST NEVER automatically add or modify inventory stock.
 * Stock is ONLY restored via explicit Scan to Update (restoreInvoiceItemsViaScan) or POS Return.
 */
if (!function_exists('syncInvoiceStockForStatusChange')) {
    function syncInvoiceStockForStatusChange($invoice, $newStatus, $oldStatus = null, $allowStockRestore = false)
    {
        if (!$invoice) return;

        // Only restore stock when explicitly invoked from Scan to Update with $allowStockRestore = true
        if ($allowStockRestore === true) {
            $normNew = strtolower(trim((string)$newStatus));
            $returnStatuses = [
                'returned', 'return', 'return to origin', 'return_to_origin',
                'returned_by_merchant', 'returned_approval'
            ];
            if (in_array($normNew, $returnStatuses)) {
                restoreInvoiceItemsViaScan($invoice, null);
            }
        }

        // Sync linked WebsiteOrder status if applicable (does not modify inventory stock)
        try {
            $webOrder = null;
            if (!empty($invoice->source_link)) {
                $webOrder = \App\Models\WebsiteOrder::where('order_no', $invoice->source_link)->first();
            }
            if (!$webOrder && !empty($invoice->id)) {
                $webOrder = \App\Models\WebsiteOrder::where('invoice_id', $invoice->id)->first();
            }
            if (!$webOrder && !empty($invoice->note)) {
                if (preg_match('/Website Order #([A-Za-z0-9_-]+)/i', $invoice->note, $m)) {
                    $webOrder = \App\Models\WebsiteOrder::where('order_no', $m[1])->first();
                }
            }
            if ($webOrder) {
                $webOrder->order_status = ucfirst($newStatus);
                $webOrder->status = strtolower($newStatus);
                $webOrder->save();
            }
        } catch (\Throwable $t) {
            \Log::warning("Failed to sync WebsiteOrder for Invoice #{$invoice->invoice_no}: " . $t->getMessage());
        }
    }
}

/**
 * Restore inventory stock ONLY for explicitly scanned / manually selected items in Scan to Update.
 *
 * @param \App\Models\Invoice $invoice
 * @param array|null $selectedItems Null = full return of all remaining unreturned qty on invoice;
 *                                  Array of [invoice_item_id => qty_to_return] = partial/specific return.
 * @return array ['restored_count' => int, 'restored_qty_total' => float, 'restored_items' => array, 'all_returned' => bool]
 */
if (!function_exists('restoreInvoiceItemsViaScan')) {
    function restoreInvoiceItemsViaScan($invoice, ?array $selectedItems = null): array
    {
        if (!$invoice) {
            return [
                'restored_count'     => 0,
                'restored_qty_total' => 0.0,
                'restored_items'     => [],
                'all_returned'       => false,
            ];
        }

        $userBranchId = auth()->check() && auth()->user() ? auth()->user()->branch_id : 2;
        $branchId = ($invoice->branch_id && $invoice->branch_id != 1)
            ? $invoice->branch_id
            : (($userBranchId && $userBranchId != 1) ? $userBranchId : 2);

        $items = \App\Models\InvoiceItem::with('product.unit')
            ->where('invoice_id', $invoice->id)
            ->get();

        $affectedProducts = [];
        $restoredItems = [];
        $restoredQtyTotal = 0.0;

        foreach ($items as $item) {
            if (!$item->product || (int)$item->product->is_service === 1) {
                continue;
            }

            $origMain = (float)(($item->main_qty !== null && (float)$item->main_qty > 0) ? $item->main_qty : ($item->actual_main ?? 1));
            $origSub  = (float)($item->sub_qty ?? 0);
            $prevRtnMain = (float)($item->rtn_main ?? 0);

            // Handle legacy items already marked is_return = 1 without rtn_main populated
            if ((int)$item->is_return === 1 && $prevRtnMain <= 0) {
                $prevRtnMain = $origMain;
            }

            $remainingMain = max(0.0, $origMain - $prevRtnMain);

            if ($selectedItems !== null) {
                if (!array_key_exists($item->id, $selectedItems) && !array_key_exists((string)$item->id, $selectedItems)) {
                    continue;
                }
                $requestedQty = (float)($selectedItems[$item->id] ?? $selectedItems[(string)$item->id] ?? 0);
                if ($requestedQty <= 0) {
                    continue;
                }
                $qtyToReturnMain = min($requestedQty, $remainingMain);
            } else {
                $qtyToReturnMain = $remainingMain;
            }

            if ($qtyToReturnMain <= 0) {
                continue;
            }

            $factor = ($item->product->unit && $item->product->unit->related_unit && $item->product->unit->related_value > 0)
                ? (float)$item->product->unit->related_value
                : 1.0;

            $newRtnMain = min($origMain, $prevRtnMain + $qtyToReturnMain);
            $newActualMain = max(0.0, $origMain - $newRtnMain);
            $isFullyReturned = ($newActualMain <= 0.0001);

            $qtyToRestoreBase = ($qtyToReturnMain * $factor) + ($isFullyReturned && $origSub > 0 && (float)($item->rtn_sub ?? 0) <= 0 ? $origSub : 0.0);

            restoreToFIFO($item->product_id, $qtyToRestoreBase, $item->product_variation_id, $branchId);

            $item->rtn_main = $newRtnMain;
            $item->actual_main = $newActualMain;
            if ($isFullyReturned && $origSub > 0) {
                $item->rtn_sub = $origSub;
                $item->actual_sub = 0;
            }
            $item->is_return = $isFullyReturned ? 1 : 0;
            $item->save();

            // Reactivate IMEI serials (all if fully returned, or first N if partial)
            if (!empty($item->imei)) {
                $imeis = array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', (string)$item->imei))));
                if (!empty($imeis)) {
                    $imeisToActivate = $isFullyReturned ? $imeis : array_slice($imeis, 0, (int)round($qtyToReturnMain));
                    if (!empty($imeisToActivate)) {
                        \App\Models\SerialNumber::where('product_id', $item->product_id)
                            ->whereIn('serial', $imeisToActivate)
                            ->update(['status' => 1]);
                    }
                }
            }

            $affectedProducts[$item->product_id] = $item->product;
            $restoredQtyTotal += $qtyToReturnMain;
            $restoredItems[] = [
                'item_id'      => $item->id,
                'product_id'   => $item->product_id,
                'product_name' => $item->product->name,
                'returned_now' => $qtyToReturnMain,
                'total_returned' => $newRtnMain,
                'sold_qty'     => $origMain,
                'remaining'    => $newActualMain,
                'is_return'    => (int)$item->is_return,
            ];
        }

        // Check if ALL non-service items on this invoice are now completely returned
        $freshItems = \App\Models\InvoiceItem::with('product')->where('invoice_id', $invoice->id)->get();
        $nonServiceItems = $freshItems->filter(fn($it) => $it->product && (int)$it->product->is_service === 0);
        $allReturned = $nonServiceItems->isNotEmpty() && $nonServiceItems->every(fn($it) => (int)$it->is_return === 1);

        // Immediately sync PurchaseItem stock_qty with true ledger for all affected products
        if (!empty($affectedProducts) && function_exists('sync_product_purchase_stock')) {
            foreach ($affectedProducts as $prod) {
                try {
                    sync_product_purchase_stock($prod, $branchId);
                } catch (\Throwable $t) {
                    \Log::warning("Failed to sync purchase stock for Product #{$prod->id}: " . $t->getMessage());
                }
            }
        }

        return [
            'restored_count'     => count($restoredItems),
            'restored_qty_total' => $restoredQtyTotal,
            'restored_items'     => $restoredItems,
            'all_returned'       => $allReturned,
        ];
    }
}




// function calculateUnitPriceUsingFIFO($productId, $requiredQty, $variationId = null)
// {
//     $product = Product::where('id', $productId)->first();
//     if ($product->is_service == 0) {
//         // Purchase query (variation থাকলে filter)
//         $purchaseItemsQuery = PurchaseItem::where('product_id', $productId)
//             ->where('stock_qty', '>', 0);

//         if ($variationId) {
//             $purchaseItemsQuery->where('product_variation_id', $variationId);
//         }

//         $purchaseItems = $purchaseItemsQuery->orderBy('id', 'asc')->get();

//         $remainingQty = $requiredQty;
//         $totalCost = 0;

//         foreach ($purchaseItems as $item) {
//             if ($remainingQty <= 0) break;

//             $availableQty = $item->stock_qty;
//             $usedQty = min($remainingQty, $availableQty);
//             $quantity = $availableQty - $usedQty;

//             $item->update(['stock_qty' => $quantity]);

//             if ($product->unit->related_unit == null) {
//                 $totalCost += $usedQty * $item->rate;
//             } else {
//                 $totalCost += ($usedQty / $product->unit->related_value) * $item->rate;
//             }

//             $remainingQty -= $usedQty;
//         }
//     } else {
//         $totalCost = 0;
//     }

//     return $totalCost;
// }


function reduceStockFIFO($productId, $requiredQty, $variationId = null, $branchId = null)
{
    $product = Product::find($productId);

    if (!$product || $product->is_service) {
        return 0;
    }

    $effectiveBranchId = ($branchId && $branchId != 1) ? $branchId : null;

    $purchaseItemsQuery = PurchaseItem::where('product_id', $productId)
        ->where('stock_qty', '>', 0);

    if ($variationId !== null && $variationId !== '') {
        $purchaseItemsQuery->where('product_variation_id', $variationId);
    } else {
        $purchaseItemsQuery->whereNull('product_variation_id');
    }

    if ($effectiveBranchId) {
        $purchaseItemsQuery->where('branch_id', $effectiveBranchId);
    }

    $purchaseItems = $purchaseItemsQuery->orderBy('date', 'asc')->orderBy('id', 'asc')->get();

    // Fallback: search across all branches
    if ($purchaseItems->isEmpty()) {
        $fallbackQuery = PurchaseItem::where('product_id', $productId)->where('stock_qty', '>', 0);
        if ($variationId !== null && $variationId !== '') {
            $fallbackQuery->where('product_variation_id', $variationId);
        } else {
            $fallbackQuery->whereNull('product_variation_id');
        }
        $purchaseItems = $fallbackQuery->orderBy('date', 'asc')->orderBy('id', 'asc')->get();
    }

    $remainingQty = $requiredQty;
    $totalCost = 0;

    foreach ($purchaseItems as $item) {
        if ($remainingQty <= 0) break;

        $availableQty = $item->stock_qty;
        $usedQty = min($remainingQty, $availableQty);

        $item->stock_qty -= $usedQty;
        $item->save();

        if ($product->unit && $product->unit->related_unit != null) {
            $totalCost += ($usedQty / ($product->unit->related_value ?: 1)) * $item->rate;
        } else {
            $totalCost += $usedQty * $item->rate;
        }

        $remainingQty -= $usedQty;
    }

    // Deduct remaining into negative on last item if needed
    if ($remainingQty > 0) {
        $anyPi = PurchaseItem::where('product_id', $productId)->orderBy('id', 'desc')->first();
        if ($anyPi) {
            $anyPi->update(['stock_qty' => $anyPi->stock_qty - $remainingQty]);
            $totalCost += $remainingQty * $anyPi->rate;
        }
    }

    return $totalCost;
}



// function productStockUpdate($productId, $requiredQty)
// {
//     $product = Product::where('id', $productId)->first();
//     if ($product && $product->is_service == 0) {
//         $purchaseItems = PurchaseItem::where('product_id', $productId)
//             ->latest()
//             ->first();

//         if ($purchaseItems) {
//             $availableQty = $purchaseItems->stock_qty ?? 0;
//             $quantity = $availableQty + $requiredQty;
//             $purchaseItems->update(['stock_qty' => $quantity]);
//         } else {
//             // যদি কোনো purchase item না থাকে তাহলে নতুনভাবে যুক্ত করার চিন্তা করুন
//             PurchaseItem::create([
//                 'product_id' => $productId,
//                 'stock_qty' => $requiredQty,
//                 // অন্যান্য প্রয়োজনীয় ফিল্ড এখানে যুক্ত করুন
//             ]);
//         }
//     }
// }







function productStockUpdate($productId, $requiredQty, $variationId = null)
{
    $product = Product::find($productId);

    if (!$product || $product->is_service == 1) {
        return;
    }

    // 🔥 CASE 1: Product has variation
    if (!empty($variationId)) {

        $purchaseItem = PurchaseItem::where('product_id', $productId)
            ->where('product_variation_id', $variationId)
            ->latest()
            ->first();

        if ($purchaseItem) {
            $purchaseItem->update([
                'stock_qty' => $purchaseItem->stock_qty + $requiredQty
            ]);
        }
        // else {
        //     PurchaseItem::create([
        //         'product_id' => $productId,
        //         'product_variation_id' => $variationId,
        //         'stock_qty' => $requiredQty,
        //     ]);
        // }

    }
    // 🔥 CASE 2: Product without variation
    else {

        $purchaseItem = PurchaseItem::where('product_id', $productId)
            ->whereNull('product_variation_id')
            ->latest()
            ->first();

        if ($purchaseItem) {
            $purchaseItem->update([
                'stock_qty' => $purchaseItem->stock_qty + $requiredQty
            ]);
        }
        // else {
        // PurchaseItem::create([
        //     'product_id' => $productId,
        //     'stock_qty' => $requiredQty,
        // ]);
        // }
    }
}











function variation_stock($variation)
{
    $userBranchId = auth()->check() && auth()->user() ? auth()->user()->branch_id : 2;
    $filterBranchId = session('branch_filter_id', $userBranchId);

    if ($userBranchId == 1) {
        // যদি super admin হয়
        if ($filterBranchId) {
            $stock = PurchaseItem::where('branch_id', $filterBranchId)
                ->where('product_variation_id', $variation)
                ->sum('stock_qty');
        } else {
            $stock = PurchaseItem::where('product_variation_id', $variation)
                ->sum('stock_qty');
        }
    } else {
        // normal user branch
        $stock = PurchaseItem::where('branch_id', $userBranchId)
            ->where('product_variation_id', $variation)
            ->sum('stock_qty');
    }

    return (float) $stock;
}



/**
 * Get only couriers that have API credentials configured in the system
 */
function getActiveCouriers()
{
    $active = [];

    // 1. Steadfast Courier API Check
    $steadfastKey = trim((string)(function_exists('get_setting') ? (get_setting('steadfast_api_key') ?: env('STEADFAST_API_KEY')) : env('STEADFAST_API_KEY')));
    $steadfastSecret = trim((string)(function_exists('get_setting') ? (get_setting('steadfast_secret_key') ?: env('STEADFAST_SECRET_KEY')) : env('STEADFAST_SECRET_KEY')));
    if (!empty($steadfastKey) || !empty($steadfastSecret)) {
        $active['Steadfast'] = 'Steadfast Courier';
    }

    // 2. Pathao Courier API Check
    $pathaoSecretToken = trim((string)(function_exists('get_setting') ? (get_setting('pathao_secret_token') ?: env('PATHAO_SECRET_TOKEN')) : env('PATHAO_SECRET_TOKEN')));
    $pathaoClientId = trim((string)(function_exists('get_setting') ? (get_setting('pathao_client_id') ?: env('PATHAO_CLIENT_ID')) : env('PATHAO_CLIENT_ID')));
    $pathaoClientSecret = trim((string)(function_exists('get_setting') ? (get_setting('pathao_client_secret') ?: env('PATHAO_CLIENT_SECRET')) : env('PATHAO_CLIENT_SECRET')));
    if (!empty($pathaoSecretToken) || (!empty($pathaoClientId) && !empty($pathaoClientSecret))) {
        $active['Pathao'] = 'Pathao Courier';
    }

    // 3. RedX API Check
    $redxToken = trim((string)(function_exists('get_setting') ? (get_setting('redx_api_token') ?: env('REDX_API_TOKEN')) : env('REDX_API_TOKEN')));
    if (!empty($redxToken)) {
        $active['RedX'] = 'RedX Courier';
    }

    // 4. CarryBee API Check
    $carrybeeKey = trim((string)(function_exists('get_setting') ? (get_setting('carrybee_api_key') ?: env('CARRYBEE_API_KEY')) : env('CARRYBEE_API_KEY')));
    if (!empty($carrybeeKey)) {
        $active['CarryBee'] = 'CarryBee';
    }

    // 5. Paperfly API Check
    $paperflyKey = trim((string)(function_exists('get_setting') ? (get_setting('paperfly_api_key') ?: env('PAPERFLY_API_KEY')) : env('PAPERFLY_API_KEY')));
    if (!empty($paperflyKey)) {
        $active['Paperfly'] = 'Paperfly';
    }

    // Fallback if none configured
    if (empty($active)) {
        $active['Steadfast'] = 'Steadfast Courier';
    }

    return $active;
}

// stead fast courier
function getSteadfastApiConfig()
{
    $apiKey = trim((string) (get_setting('steadfast_api_key') ?: env('STEADFAST_API_KEY')));
    $secretKey = trim((string) (get_setting('steadfast_secret_key') ?: env('STEADFAST_SECRET_KEY')));

    if (empty($apiKey) && !empty($secretKey)) {
        $apiKey = $secretKey;
    } elseif (empty($secretKey) && !empty($apiKey)) {
        $secretKey = $apiKey;
    }

    $baseUrl = rtrim((string) env('STEADFAST_BASE_URL', 'https://portal.packzy.com/api/v1'), '/');
    if (str_contains($baseUrl, 'portal.steadfast.com.bd') || empty($baseUrl)) {
        $baseUrl = 'https://portal.packzy.com/api/v1';
    }

    return [
        'api_key' => $apiKey,
        'secret_key' => $secretKey,
        'base_url' => $baseUrl,
    ];
}

function sanitizeSteadfastText($text, int $maxLen): string
{
    $str = (string) ($text ?? '');
    if ($str === '') {
        return '';
    }

    // Repair any broken/truncated UTF-8 byte sequences first
    $str = mb_convert_encoding($str, 'UTF-8', 'UTF-8');

    // Strip 4-byte UTF-8 emojis/symbols, variation selectors, and zero-width characters
    $cleaned = preg_replace('/[\x{10000}-\x{10FFFF}\x{200B}-\x{200D}\x{FE00}-\x{FE0F}\x{FEFF}]/u', '', $str);
    if ($cleaned !== null) {
        $str = $cleaned;
    }

    // Collapse control chars and newlines/tabs into single spaces
    $collapsed = preg_replace('/[\x00-\x1F\x7F\s]+/u', ' ', $str);
    if ($collapsed !== null) {
        $str = $collapsed;
    }

    return mb_substr(trim($str), 0, $maxLen, 'UTF-8');
}

function sendSteadfastCreateOrderRequest(array $cfg, array $payload): array
{
    $response = Http::withoutVerifying()
        ->timeout(15)
        ->connectTimeout(5)
        ->withHeaders([
            'Api-Key' => $cfg['api_key'],
            'Secret-Key' => $cfg['secret_key'],
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ])->post($cfg['base_url'] . '/create_order', $payload);

    $json = $response->json();
    if (!is_array($json)) {
        $rawSnippet = mb_substr(trim(strip_tags((string) $response->body())), 0, 180);
        return [
            'http_status' => $response->status(),
            'data' => [
                'status' => $response->status() ?: 500,
                'message' => 'Steadfast HTTP ' . $response->status() . (!empty($rawSnippet) ? ": {$rawSnippet}" : ' (Empty response)'),
            ],
        ];
    }

    return [
        'http_status' => $response->status(),
        'data' => $json,
    ];
}

function placeOrder($invoice, $recipient_name, $recipient_phone, $recipient_address, $cod_amount, $note)
{
    try {
        $cfg = getSteadfastApiConfig();
        if (empty($cfg['api_key']) && empty($cfg['secret_key'])) {
            return [
                'status' => 400,
                'message' => 'Steadfast API Key and Secret Key are missing. Please enter them in Settings > Operational.'
            ];
        }

        // Sanitize UTF-8, strip 4-byte emojis, and enforce Steadfast field length limits
        $cleanName = sanitizeSteadfastText($recipient_name, 100) ?: 'Customer';
        $cleanAddress = sanitizeSteadfastText($recipient_address, 250);
        $cleanNote = sanitizeSteadfastText($note, 250);

        $payload = [
            'invoice' => trim((string) $invoice),
            'recipient_name' => $cleanName,
            'recipient_phone' => trim((string) $recipient_phone),
            'recipient_address' => $cleanAddress,
            'cod_amount' => (float) $cod_amount,
            'note' => $cleanNote,
        ];

        $attempt = sendSteadfastCreateOrderRequest($cfg, $payload);
        $json = $attempt['data'];
        $httpStatus = $attempt['http_status'];

        $isServerErr = ($httpStatus >= 500)
            || (($json['status'] ?? null) == 500)
            || str_contains(strtolower((string) ($json['message'] ?? '')), 'server error');

        // Retry once without note if Steadfast threw 500 Server Error and a note was present
        if ($isServerErr && $cleanNote !== '') {
            $retryPayload = $payload;
            $retryPayload['note'] = '';
            $retryAttempt = sendSteadfastCreateOrderRequest($cfg, $retryPayload);
            if (($retryAttempt['data']['status'] ?? null) == 200) {
                return $retryAttempt['data'];
            }
            $json = $retryAttempt['data'];
            $httpStatus = $retryAttempt['http_status'];
        }

        if (($json['status'] ?? null) != 200) {
            \Log::warning("Steadfast create_order rejected {$invoice}", [
                'http_status' => $httpStatus,
                'payload' => $payload,
                'response' => $json,
            ]);
            $json['debug_summary'] = sprintf(
                'Inv: %s | Name: %s | Phone: %s | Addr: %s | COD: %s',
                $payload['invoice'],
                mb_substr($payload['recipient_name'], 0, 30),
                $payload['recipient_phone'],
                mb_substr($payload['recipient_address'], 0, 60),
                $payload['cod_amount']
            );
        }

        return $json;
    } catch (\Exception $e) {
        \Log::error('Steadfast Order Placement Error: ' . $e->getMessage());
        return [
            'status' => 500,
            'message' => $e->getMessage()
        ];
    }
}

function steadfastStatusByInvoice($invoiceNo)
{
    try {
        $cfg = getSteadfastApiConfig();
        if (empty($cfg['api_key']) || empty($invoiceNo)) {
            return [];
        }

        $response = Http::withoutVerifying()
            ->timeout(8)
            ->connectTimeout(3)
            ->withHeaders([
                'Api-Key' => $cfg['api_key'],
                'Secret-Key' => $cfg['secret_key'],
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])->get($cfg['base_url'] . '/status_by_invoice/' . rawurlencode(trim((string) $invoiceNo)));

        return $response->json() ?? [];
    } catch (\Exception $e) {
        \Log::error('Steadfast Status By Invoice Error: ' . $e->getMessage());
        return [];
    }
}

// pathao courier
function getPathaoAccessToken()
{
    return Cache::remember('pathao_access_token', 3600, function () {
        try {
            $secretToken = get_setting('pathao_secret_token') ?: env('PATHAO_SECRET_TOKEN');
            if ($secretToken) {
                return $secretToken;
            }

            $clientId = get_setting('pathao_client_id') ?: env('PATHAO_CLIENT_ID');
            $clientSecret = get_setting('pathao_client_secret') ?: env('PATHAO_CLIENT_SECRET');
            $username = get_setting('pathao_username') ?: env('PATHAO_USERNAME');
            $password = get_setting('pathao_password') ?: env('PATHAO_PASSWORD');
            $baseUrl = rtrim(get_setting('pathao_base_url') ?: env('PATHAO_BASE_URL', 'https://api-hermes.pathao.com'), '/');

            $response = Http::withHeaders([
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])->post($baseUrl . '/aladdin/api/v1/issue-token', [
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'grant_type' => 'password',
                'username' => $username,
                'password' => $password,
            ]);

            if ($response->successful()) {
                $data = $response->json();
                return $data['access_token'] ?? null;
            }
        } catch (\Exception $e) {
            \Log::error('Pathao Access Token Cache Error: ' . $e->getMessage());
        }
        return null;
    });
}

function getPathaoDefaultStoreId($token = null)
{
    $settingStoreId = get_setting('pathao_store_id') ?: env('PATHAO_STORE_ID');
    if (!empty($settingStoreId)) {
        return (int)$settingStoreId;
    }

    if (!$token) {
        $token = getPathaoAccessToken();
    }

    if ($token) {
        $stores = getStoreList($token);
        if (isset($stores['data'][0]['store_id'])) {
            return (int)$stores['data'][0]['store_id'];
        }
    }

    return 371574; // Fallback to merchant's main store ID
}

function placePathaoOrder($storeId, $merchantOrderId, $recipientName, $recipientPhone, $recipientAddress, $recipientCity, $recipientZone, $recipientArea, $deliveryType, $itemType, $specialInstruction, $itemQuantity, $itemWeight, $amountToCollect)
{
    try {
        $token = getPathaoAccessToken();
        if (!$token) {
            return [
                'status' => 500,
                'message' => 'Pathao access token could not be issued. Please check your Pathao API credentials.'
            ];
        }

        if (empty($storeId) || $storeId == 1 || $storeId == '1') {
            $storeId = getPathaoDefaultStoreId($token);
        }

        $baseUrl = rtrim(get_setting('pathao_base_url') ?: env('PATHAO_BASE_URL', 'https://api-hermes.pathao.com'), '/');

        $response = Http::withHeaders([
            'Content-Type' => 'application/json; charset=UTF-8',
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json'
        ])->post($baseUrl . '/aladdin/api/v1/orders', [
            'store_id' => (int)$storeId,
            'merchant_order_id' => (string)$merchantOrderId,
            'recipient_name' => $recipientName,
            'recipient_phone' => $recipientPhone,
            'recipient_address' => $recipientAddress,
            'recipient_city' => (int)($recipientCity ?: 1),
            'recipient_zone' => (int)($recipientZone ?: 1),
            'recipient_area' => (int)($recipientArea ?: 1),
            'delivery_type' => (int)($deliveryType ?: 48),
            'item_type' => (int)($itemType ?: 2),
            'special_instruction' => $specialInstruction,
            'item_quantity' => (int)($itemQuantity ?: 1),
            'item_weight' => (float)($itemWeight ?: 0.5),
            'amount_to_collect' => (int)$amountToCollect
        ]);

        return $response->json();
    } catch (\Exception $e) {
        \Log::error('Pathao Order Placement Error: ' . $e->getMessage());
        return [
            'status' => 500,
            'message' => $e->getMessage()
        ];
    }
}

function getStoreList($accessToken)
{
    $baseUrl = rtrim(get_setting('pathao_base_url') ?: env('PATHAO_BASE_URL', 'https://api-hermes.pathao.com'), '/');
    $response = Http::withHeaders([
        'Content-Type' => 'application/json; charset=UTF-8',
        'Authorization' => 'Bearer ' . $accessToken,
        'Accept' => 'application/json'
    ])->get($baseUrl . '/aladdin/api/v1/store-list', []);

    if ($response->successful()) {
        return $response->json(); // Returns store list
    }
    return $response->json(); // Returns error message
}
function getCityList($accessToken)
{
    $response = Http::withHeaders([
        'Content-Type' => 'application/json; charset=UTF-8',
        'Authorization' => 'Bearer ' . $accessToken,
    ])->get(env('PATHAO_BASE_URL') . '/aladdin/api/v1/city-list', []);

    if ($response->successful()) {
        return $response->json(); // Returns the city list
    }
    return $response->json(); // Returns error message
}
function getZoneList($cityId, $accessToken)
{
    $response = Http::withHeaders([
        'Content-Type' => 'application/json; charset=UTF-8',
        'Authorization' => 'Bearer ' . $accessToken,
    ])->get(env('PATHAO_BASE_URL') . "/aladdin/api/v1/cities/{$cityId}/zone-list", []);

    if ($response->successful()) {
        return $response->json(); // Returns zone list
    }
    return $response->json(); // Returns error message
}
function getAreaList($zoneId, $accessToken)
{
    $response = Http::withHeaders([
        'Content-Type' => 'application/json; charset=UTF-8',
        'Authorization' => 'Bearer ' . $accessToken,
    ])->get(env('PATHAO_BASE_URL') . "/aladdin/api/v1/zones/{$zoneId}/area-list", []);
    if ($response->successful()) {
        return $response->json(); // Returns area list
    }
    return $response->json(); // Returns error message
}

function getOrderSummary($consignmentId, $accessToken)
{
    try {
        $response = Http::withHeaders([
            'Content-Type' => 'application/json; charset=UTF-8',
            'Authorization' => 'Bearer ' . $accessToken,
        ])->get(env('PATHAO_BASE_URL') . "/aladdin/api/v1/orders/{$consignmentId}/info");

        if ($response->successful()) {
            return $response->json();
        }
        return $response->json() ?? [];
    } catch (\Exception $e) {
        \Log::error('Pathao Get Order Summary Error: ' . $e->getMessage());
        return [];
    }
}

function status($consignmentId)
{
    try {
        $cfg = getSteadfastApiConfig();

        $response = Http::withoutVerifying()
            ->timeout(5)
            ->connectTimeout(3)
            ->withHeaders([
                'Api-Key' => $cfg['api_key'],
                'Secret-Key' => $cfg['secret_key'],
                'Content-Type' => 'application/json'
            ])->get($cfg['base_url'] . "/status_by_cid/{$consignmentId}");

        if ($response->successful()) {
            return $response->json();
        }
        return $response->json() ?? [];
    } catch (\Exception $e) {
        \Log::error('Steadfast Status Error: ' . $e->getMessage());
        return [];
    }
}


function barcodeNew($code)
{
    // dd($code);
    $generatorSVG = new BarcodeGeneratorSVG();
    $code = $generatorSVG->getBarcode($code, $generatorSVG::TYPE_CODE_128, 1.3, 33);
    return $code;
}

function logActivity($action, $description = null, $model = null, $data = null)
{
    try {
        $log = new \App\Models\ActivityLog();
        $log->user_id = auth()->id();
        $log->branch_id = session('branch_filter_id') ?? (auth()->check() ? auth()->user()->branch_id : null);
        $log->action = $action;
        $log->description = $description;
        if ($model) {
            if (is_object($model)) {
                $log->model_type = get_class($model);
                $log->model_id = $model->id ?? null;
                
                // Auto capture model data if not provided
                if (!$data) {
                    $data = $model->toArray();
                }
            } else if (is_array($model)) {
                if (!$data) {
                    $data = $model;
                }
            }
        }

        if ($data) {
            $log->data = is_array($data) ? json_encode($data) : $data;
        }

        $log->ip_address = request()->ip();
        $log->save();
    } catch (\Throwable $e) {
        \Log::error("Activity Log Error: " . $e->getMessage());
    }
}

function recalculateInvoiceProfit($productId, $branchId)
{
    $product = \App\Models\Product::find($productId);
    if (!$product || $product->is_service == 1) {
        return;
    }

    $purchaseItems = \App\Models\PurchaseItem::where('product_id', $productId)
        ->where('branch_id', $branchId)
        ->orderBy('date', 'asc')
        ->orderBy('id', 'asc')
        ->get();

    $factor = ($product->unit && $product->unit->related_value) ? $product->unit->related_value : 1;
    foreach ($purchaseItems as $pi) {
        if ($product->unit && $product->unit->related_unit == null) {
            $pi->temp_qty = $pi->main_qty;
        } else {
            $pi->temp_qty = ($pi->main_qty * $factor) + $pi->sub_qty;
        }
    }

    $invoiceItems = \App\Models\InvoiceItem::where('product_id', $productId)
        ->where('branch_id', $branchId)
        ->orderBy('date', 'asc')
        ->orderBy('id', 'asc')
        ->get();

    foreach ($invoiceItems as $ii) {
        if ($product->unit && $product->unit->related_unit == null) {
            $saleQty = $ii->main_qty;
        } else {
            $saleQty = ($ii->main_qty * $factor) + ($ii->sub_qty ?? 0);
        }

        $remainingQty = $saleQty;
        $totalCost = 0;

        foreach ($purchaseItems as $pi) {
            if ($remainingQty <= 0) break;

            $availableQty = $pi->temp_qty;
            if ($availableQty <= 0) continue;

            $usedQty = min($remainingQty, $availableQty);
            
            if ($product->unit && $product->unit->related_unit == null) {
                $totalCost += $usedQty * $pi->rate;
            } else {
                $totalCost += ($usedQty / $factor) * $pi->rate;
            }

            $pi->temp_qty -= $usedQty;
            $remainingQty -= $usedQty;
        }

        if ($remainingQty > 0 && $purchaseItems->isNotEmpty()) {
            $lastPi = $purchaseItems->last();
            if ($product->unit && $product->unit->related_unit == null) {
                $totalCost += $remainingQty * $lastPi->rate;
            } else {
                $totalCost += ($remainingQty / $factor) * $lastPi->rate;
            }
        }

        $ii->pur_subtotal = $totalCost;
        $ii->save();
    }
}

/**
 * Resolve a scanned barcode (which may be a variation barcode = product_barcode + variation_id)
 * back to the parent product ID and optional variation ID.
 *
 * Returns: ['product_id' => int|null, 'variation_id' => int|null, 'product' => Product|null]
 */
if (!function_exists('resolveProductAndVariationFromBarcode')) {
    function resolveProductAndVariationFromBarcode($scannedCode)
    {
        $scannedCode = trim($scannedCode);

        // 1. First try exact match on product barcode
        $product = \App\Models\Product::where('barcode', $scannedCode)->first();
        if ($product) {
            return [
                'product_id'   => $product->id,
                'variation_id' => null,
                'product'      => $product,
            ];
        }

        // 2. Try to parse as concatenated barcode: product_barcode + variation_id
        if (is_numeric($scannedCode) && strlen($scannedCode) >= 3) {
            $candidates = \App\Models\Product::whereNotNull('barcode')
                ->where('status', 1)
                ->whereRaw('? LIKE CONCAT(barcode, "%")', [$scannedCode])
                ->get(['id', 'barcode']);

            foreach ($candidates as $candidate) {
                $base = (string) $candidate->barcode;
                if ($base === '' || strpos($scannedCode, $base) !== 0) {
                    continue;
                }
                $suffix = substr($scannedCode, strlen($base));
                if (!is_numeric($suffix) || $suffix === '') {
                    continue;
                }
                $variationId = (int) $suffix;
                $variationExists = \App\Models\ProductVariation::where('id', $variationId)
                    ->where('product_id', $candidate->id)
                    ->exists();
                if ($variationExists) {
                    return [
                        'product_id'   => $candidate->id,
                        'variation_id' => $variationId,
                        'product'      => $candidate,
                    ];
                }
            }
        }

        return ['product_id' => null, 'variation_id' => null, 'product' => null];
    }
}

if (!function_exists('zatca_qr_code')) {
    /**
     * Generate ZATCA Phase-1 Base64 TLV string for QR Code
     *
     * @param string $sellerName Business Name
     * @param string $vatNumber 15-digit VAT Number
     * @param string|\DateTimeInterface $timestamp Invoice Timestamp
     * @param float|string $totalAmount Invoice Total (including VAT)
     * @param float|string $vatAmount VAT/Tax Amount
     * @return string Base64 string
     */
    function zatca_qr_code($sellerName, $vatNumber, $timestamp, $totalAmount, $vatAmount)
    {
        return \App\Services\ZatcaService::generateBase64Qr(
            $sellerName,
            $vatNumber,
            $timestamp,
            $totalAmount,
            $vatAmount
        );
    }
}

if (!function_exists('autoPayInvoiceDue')) {
    /**
     * Auto clear due for an invoice when courier delivers the product or when user clears due manually
     *
     * @param \App\Models\Invoice $invoice
     * @param int|null $bankId
     * @param string|null $paymentDate
     * @return bool
     */
    function autoPayInvoiceDue($invoice, $bankId = null, $paymentDate = null)
    {
        if (!$invoice || $invoice->total_due <= 0 || $invoice->status == 2) {
            return false;
        }

        if (!$bankId) {
            $defaultBank = \App\Models\BankAccount::where('status', 1)->first();
            $bankId = $defaultBank ? $defaultBank->id : 1;
        }

        $transDate = $paymentDate ?: \Illuminate\Support\Carbon::now()->format('Y-m-d');
        $dueAmount = (float) $invoice->total_due;

        $invoice->total_paid = (float) $invoice->total_paid + $dueAmount;
        $invoice->due_pay = (float) $invoice->due_pay + $dueAmount;
        $invoice->total_due = 0.00;
        $invoice->status = 1; // Mark as paid

        \Illuminate\Support\Facades\DB::transaction(function () use ($invoice, $dueAmount, $bankId, $transDate) {
            $invoice->save();

            // 1. Create Bank Transaction (Deposit)
            $bank_transaction = new \App\Models\BankTransaction();
            $bank_transaction->trans_type = 'deposit';
            $bank_transaction->pay_type = 'duepay';
            $bank_transaction->branch_id = $invoice->branch_id;
            $bank_transaction->date = $transDate;
            $bank_transaction->bank_id = $bankId;
            $bank_transaction->invoice_id = $invoice->id;
            $bank_transaction->amount = $dueAmount;
            $bank_transaction->created_by = auth()->id() ?? $invoice->created_by ?? 1;
            $bank_transaction->save();

            // 2. Create Customer Transaction (Received from Customer)
            $transaction = new \App\Models\Transaction();
            $transaction->transaction_type = 'Received from Customer';
            $transaction->branch_id = $invoice->branch_id;
            $transaction->date = $transDate;
            $transaction->bank_id = $bankId;
            $transaction->invoice_id = $invoice->id;
            $transaction->customer_id = $invoice->customer_id;
            $transaction->debit = null;
            $transaction->credit = $dueAmount;
            $transaction->created_by = auth()->id() ?? $invoice->created_by ?? 1;
            $transaction->save();
        });

        logActivity('Courier Due Payment', "Due paid {$dueAmount} for invoice #{$invoice->invoice_no}", $invoice);
        return true;
    }
}

if (!function_exists('syncInvoiceCourierStatusAndAutoPay')) {
    /**
     * Sync courier status for an invoice and auto pay due if delivered
     *
     * @param \App\Models\Invoice $invoice
     * @return bool Returns true if due was auto paid
     */
    function syncInvoiceCourierStatusAndAutoPay($invoice)
    {
        if (!$invoice || $invoice->total_due <= 0 || $invoice->status == 2) {
            return false;
        }

        $deliveredStatuses = [
            'delivered',
            'delivered approval pending',
            'delivered_approval_pending',
            'delivery completed',
            'delivery_completed',
            'completed'
        ];

        // 1. Check if DB order_status is already delivered
        if (!empty($invoice->order_status)) {
            $normalizedDbStatus = strtolower(trim(str_replace(['_', '-'], ' ', $invoice->order_status)));
            if (in_array($normalizedDbStatus, $deliveredStatuses) || str_contains($normalizedDbStatus, 'delivered')) {
                return autoPayInvoiceDue($invoice);
            }
        }

        // 2. Fetch live status if consignment_id is present
        if (!empty($invoice->consignment_id)) {
            $curStatus = strtolower(trim((string)$invoice->order_status));
            if (in_array($curStatus, ['rts', 'returned', 'return', 'delivered', 'completed'])) {
                return false; // Protect RTS, Returned, and Delivered orders from auto-move
            }
            $cType = strtolower(trim($invoice->courier_type ?? ''));
            $fetchedStatus = null;

            if ($cType == 'pathao') {
                $token = getPathaoAccessToken();
                if ($token) {
                    $summary = getOrderSummary($invoice->consignment_id, $token);
                    $fetchedStatus = $summary['data']['order_status'] ?? null;
                }
            } else {
                // Steadfast or default
                $summary = status($invoice->consignment_id);
                $fetchedStatus = $summary['delivery_status'] ?? null;
            }

            if ($fetchedStatus) {
                $invoice->order_status = mapCourierStatus($fetchedStatus);
                $invoice->save();

                $normalizedStatus = strtolower(trim(str_replace(['_', '-'], ' ', $fetchedStatus)));

                if (in_array($normalizedStatus, $deliveredStatuses) || str_contains($normalizedStatus, 'delivered')) {
                    return autoPayInvoiceDue($invoice);
                }
            }
        }

        return false;
    }
}

if (!function_exists('mapCourierStatus')) {
    function mapCourierStatus(?string $rawStatus): string
    {
        if (empty($rawStatus)) {
            return 'In Courier';
        }

        $clean = strtolower(trim(str_replace(['-', '_'], ' ', $rawStatus)));

        // In Review / Initial unknown courier status
        if (str_contains($clean, 'review') || in_array($clean, ['in review', 'review', 'in review approval', 'unknown'])) {
            return 'In Review';
        }

        // Partial
        if (str_contains($clean, 'partial') || in_array($clean, ['partial delivered', 'partially delivered', 'partial', 'partial delivery', 'partial delivered approval pending'])) {
            return 'Partial';
        }

        // Pending
        if (in_array($clean, ['pending', 'order placed', 'pending pickup', 'pickup pending', 'order pending'])) {
            return 'Pending';
        }

        // In Transit / Delivery processing
        if (str_contains($clean, 'transit') || in_array($clean, ['in transit', 'transit', 'picked', 'picked up', 'picking up', 'shipped', 'out for delivery', 'dispatch', 'dispatched', 'delivery processing', 'delivery_processing', 'delivering'])) {
            return 'In Transit';
        }

        // COD Processing / Delivered Approval Pending
        if (in_array($clean, ['delivered approval pending', 'delivered_approval_pending', 'cod processing', 'cod_processing', 'delivered approval'])) {
            return 'Delivered Approval Pending';
        }

        // Delivered
        if (in_array($clean, ['delivered', 'completed'])) {
            return 'Delivered';
        }

        // Return Requests / Returned
        if (str_contains($clean, 'return') || in_array($clean, ['returned', 'returned approval', 'returned by merchant', 'return', 'return requested', 'return_requested', 'pending return', 'return pending', 'return requests'])) {
            return 'Returned';
        }

        // On Hold / Rescheduled
        if (str_contains($clean, 'hold') || in_array($clean, ['hold', 'on hold', 'hold approval', 'rescheduled', 'reschedule'])) {
            return 'On Hold';
        }

        // RTS
        if (in_array($clean, ['rts', 'approved'])) {
            return 'RTS';
        }

        // Processing
        if (in_array($clean, ['processing'])) {
            return 'Processing';
        }

        // In Courier
        if (in_array($clean, ['in courier', 'courier'])) {
            return 'In Courier';
        }

        return ucwords($clean);
    }
}

if (!function_exists('findInvoiceForScan')) {
    /**
     * Find an invoice by any identifier:
     * - Consignment ID (with or without #, with or without barcode prefix)
     * - Invoice No (with or without WC- or INV- prefix)
     * - WooCommerce Order ID
     * - Website Order No / ID
     * - Customer Phone Number (full or 10-11 digits)
     * - Unique ID or Ref No
     * - Database ID (primary key)
     */
    function findInvoiceForScan($rawBarcode)
    {
        if (empty($rawBarcode)) {
            return null;
        }

        // 1. Sanitize input: strip control characters, zero-width chars, and trim
        $barcode = preg_replace('/[\x00-\x1F\x7F]/u', '', (string)$rawBarcode);
        $barcode = trim($barcode);

        if (empty($barcode)) {
            return null;
        }

        // 2. Remove standard hardware barcode AIM identifiers (e.g. ]C1, ]e0, ]A0, ]I0, ]Q1)
        $barcode = preg_replace('/^\][a-zA-Z0-9]{2}/', '', $barcode);
        $barcode = trim($barcode);

        // 3. Extract identifier variations
        $noHash = trim(ltrim($barcode, '#'));
        $withHash = '#' . $noHash;
        $digitsOnly = preg_replace('/\D/', '', $barcode);

        $wcPrefixed = str_starts_with(strtoupper($noHash), 'WC-') ? $noHash : 'WC-' . $noHash;
        $invPrefixed = str_starts_with(strtoupper($noHash), 'INV-') ? $noHash : 'INV-' . $noHash;

        $candidates = array_values(array_unique(array_filter([
            $barcode,
            $noHash,
            $withHash,
            $wcPrefixed,
            $invPrefixed,
            $digitsOnly,
        ])));

        // 4. Tiered priority search so exact invoice/consignment matches NEVER collide with partial/older matches
        $baseLoad = ['customer', 'invoiceItems.product'];

        // Tier 1: Exact invoice_no match
        $invoice = \App\Models\Invoice::with($baseLoad)
            ->whereIn('invoice_no', $candidates)
            ->orderBy('id', 'desc')
            ->first();

        // Tier 2: Exact consignment_id match
        if (!$invoice) {
            $invoice = \App\Models\Invoice::with($baseLoad)
                ->whereIn('consignment_id', $candidates)
                ->orderBy('id', 'desc')
                ->first();
        }

        // Tier 3: Exact unique_id, ref_no, source_link, or woocommerce_order_id match
        if (!$invoice) {
            $invoice = \App\Models\Invoice::with($baseLoad)
                ->where(function ($q) use ($candidates, $digitsOnly) {
                    $q->whereIn('unique_id', $candidates)
                      ->orWhereIn('ref_no', $candidates)
                      ->orWhereIn('source_link', $candidates)
                      ->orWhereIn('woocommerce_order_id', $candidates);
                    if (!empty($digitsOnly) && strlen($digitsOnly) <= 10) {
                        $q->orWhere('woocommerce_order_id', (int)$digitsOnly);
                    }
                })
                ->orderBy('id', 'desc')
                ->first();
        }

        // Tier 4: Exact websiteOrder.order_no match
        if (!$invoice) {
            $invoice = \App\Models\Invoice::with($baseLoad)
                ->whereHas('websiteOrder', function ($wq) use ($candidates) {
                    $wq->whereIn('order_no', $candidates);
                })
                ->orderBy('id', 'desc')
                ->first();
        }

        // Tier 5: Exact Database Primary Key ID match (short purely numeric ID)
        if (!$invoice && is_numeric($noHash) && (int)$noHash > 0 && strlen($noHash) <= 8) {
            $invoice = \App\Models\Invoice::with($baseLoad)->find((int)$noHash);
        }

        // Tier 6: Partial LIKE match on consignment_id, ref_no, or websiteOrder.order_no (latest first)
        if (!$invoice && !empty($noHash) && strlen($noHash) >= 4) {
            $invoice = \App\Models\Invoice::with($baseLoad)
                ->where(function ($q) use ($noHash, $digitsOnly) {
                    $q->where('consignment_id', 'LIKE', "%{$noHash}%")
                      ->orWhere('ref_no', 'LIKE', "%{$noHash}%");
                    if (!empty($digitsOnly) && strlen($digitsOnly) >= 5 && $digitsOnly !== $noHash) {
                        $q->orWhere('consignment_id', 'LIKE', "%{$digitsOnly}%");
                    }
                    $q->orWhereHas('websiteOrder', function ($wq) use ($noHash) {
                        $wq->where('order_no', 'LIKE', "%{$noHash}%");
                    });
                })
                ->orderBy('id', 'desc')
                ->first();
        }

        // Tier 7: Customer phone match (>= 10 digits, latest first)
        if (!$invoice && !empty($digitsOnly) && strlen($digitsOnly) >= 10) {
            $invoice = \App\Models\Invoice::with($baseLoad)
                ->where(function ($q) use ($digitsOnly) {
                    $q->whereHas('customer', function ($cq) use ($digitsOnly) {
                        $cq->where('phone', 'LIKE', "%{$digitsOnly}%");
                    })->orWhereHas('websiteOrder', function ($wq) use ($digitsOnly) {
                        $wq->where('phone', 'LIKE', "%{$digitsOnly}%")
                           ->orWhere('customer_phone', 'LIKE', "%{$digitsOnly}%");
                    });
                })
                ->orderBy('id', 'desc')
                ->first();
        }

        // 5. Fallback via WebsiteOrder directly if not linked via invoice relationship yet
        if (!$invoice && class_exists('\App\Models\WebsiteOrder')) {
            $websiteOrder = \App\Models\WebsiteOrder::where(function ($wq) use ($candidates, $noHash, $digitsOnly) {
                $wq->whereIn('order_no', $candidates);
                if (!empty($noHash) && strlen($noHash) >= 4) {
                    $wq->orWhere('order_no', 'LIKE', "%{$noHash}%");
                }
                if (!empty($digitsOnly) && strlen($digitsOnly) >= 10) {
                    $wq->orWhere('phone', 'LIKE', "%{$digitsOnly}%")
                       ->orWhere('customer_phone', 'LIKE', "%{$digitsOnly}%");
                }
            })->latest('id')->first();

            if ($websiteOrder && !empty($websiteOrder->invoice_id)) {
                $invoice = \App\Models\Invoice::with($baseLoad)->find($websiteOrder->invoice_id);
            }
        }

        return $invoice;
    }
}



