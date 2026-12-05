@extends('backend.layouts.master')
@section('section-title', 'Invoice')
@section('page-title', 'Invoice List')
@if (check_permission('invoice.create'))
    @section('action-button')
        <a href="{{ route('invoice.create') }}" class="btn add_list_btn">
            <i class="mr-2 feather icon-plus"></i>
            Add Invoice
        </a>
    @endsection
@endif
@push('css')
    <style>
        @media print {
            @page {
                size: 75mm 100mm;
                margin: 0;
            }
            body {
                margin: 0 !important;
                padding: 0 !important;
                background: #ffffff !important;
            }

            .shipping-label-card {
                width: 75mm !important;
                max-width: 75mm !important;
                min-height: 100mm !important;
                border: none !important;
                border-radius: 0 !important;
                box-shadow: none !important;
                page-break-inside: avoid !important;
                page-break-after: always !important;
                break-after: page !important;
            }

            .modal,
            .modal-backdrop {
                display: none !important;
            }
        }

        .table-responsive,
        .online-table-responsive {
            overflow-x: auto !important;
            -webkit-overflow-scrolling: touch !important;
            touch-action: pan-x pan-y !important;
            width: 100% !important;
            max-width: 100% !important;
            position: relative;
        }

        .card_style {
            overflow: hidden !important;
            width: 100% !important;
            max-width: 100% !important;
        }

        .card-body {
            max-width: 100% !important;
        }

        #datatable-buttons {
            min-width: 1350px !important;
            width: 100% !important;
        }

        /* Escape table-responsive overflow clipping so Action dropdown items are never cut off */
        #datatable-buttons .dropdown-menu {
            position: fixed !important;
            z-index: 9999 !important;
            margin: 0 !important;
            transform: none !important;
            box-shadow: 0 10px 25px -5px rgba(15, 23, 42, 0.2), 0 8px 10px -6px rgba(15, 23, 42, 0.1) !important;
            border: 1px solid #cbd5e1 !important;
            border-radius: 8px !important;
        }

        /* Visible scrollbar on mobile and desktop so user easily sees they can scroll right */
        .online-table-responsive::-webkit-scrollbar,
        .table-responsive::-webkit-scrollbar {
            height: 9px !important;
            display: block !important;
        }
        .online-table-responsive::-webkit-scrollbar-track,
        .table-responsive::-webkit-scrollbar-track {
            background: #f1f5f9 !important;
            border-radius: 4px;
        }
        .online-table-responsive::-webkit-scrollbar-thumb,
        .table-responsive::-webkit-scrollbar-thumb {
            background: #3b82f6 !important;
            border-radius: 4px;
        }
        .online-table-responsive::-webkit-scrollbar-thumb:hover,
        .table-responsive::-webkit-scrollbar-thumb:hover {
            background: #1d4ed8 !important;
        }

        /* Details Modal Theme Adaptability */
        .summary-box-modal {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 15px;
            transition: all 0.3s ease;
        }
        .modal-detail-label {
            font-size: 11px;
            font-weight: 700;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 2px;
        }
        .modal-detail-value {
            font-size: 14px;
            font-weight: 600;
            color: #1e293b;
        }
        
        /* Dark Mode Overrides for Details Modal */
        .dark-theme .modal-content,
        body.dark-theme .modal-content {
            background-color: #1e293b !important;
            color: #f1f5f9 !important;
            border-color: #334155 !important;
        }
        .dark-theme .summary-box-modal,
        body.dark-theme .summary-box-modal {
            background-color: #0f172a !important;
            border-color: #334155 !important;
        }
        .dark-theme .modal-detail-label,
        body.dark-theme .modal-detail-label {
            color: #94a3b8 !important;
        }
        .dark-theme .modal-detail-value,
        body.dark-theme .modal-detail-value {
            color: #f1f5f9 !important;
        }
        .dark-theme .modal-body .table,
        body.dark-theme .modal-body .table {
            color: #f1f5f9 !important;
        }
        .dark-theme .modal-body .table thead th,
        body.dark-theme .modal-body .table thead th {
            background-color: #0f172a !important;
            color: #f1f5f9 !important;
            border-color: #334155 !important;
        }
        .dark-theme .modal-body .table td,
        body.dark-theme .modal-body .table td {
            border-color: #334155 !important;
            color: #f1f5f9 !important;
        }
        .dark-theme .modal-body .bg-light,
        body.dark-theme .modal-body .bg-light {
            background-color: #0f172a !important;
        }
        .dark-theme .modal-body .text-muted,
        body.dark-theme .modal-body .text-muted {
            color: #94a3b8 !important;
        }
        /* Status Carousel Styling */
        .online-carousel-wrapper {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 14px;
            position: relative;
        }
        .online-carousel-nav {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            color: #64748b;
            flex-shrink: 0;
            box-shadow: 0 1px 2px rgba(0,0,0,0.05);
            transition: all 0.2s;
        }
        .online-carousel-nav:hover {
            background: #f1f5f9;
            color: #1e293b;
        }
        .online-pills-track {
            display: flex;
            align-items: center;
            gap: 8px;
            overflow-x: auto;
            scroll-behavior: smooth;
            scrollbar-width: none;
            -ms-overflow-style: none;
            padding: 4px 2px;
            flex: 1;
        }
        .online-pills-track::-webkit-scrollbar {
            display: none;
        }
        .online-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 13px;
            border-radius: 20px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            font-size: 12.5px;
            font-weight: 600;
            color: #475569;
            white-space: nowrap;
            text-decoration: none;
            transition: all 0.2s ease;
        }
        .online-pill:hover {
            background: #f8fafc;
            border-color: #cbd5e1;
            color: #1e293b;
        }
        .online-pill.active {
            background: #2563eb;
            color: #ffffff;
            border-color: #2563eb;
            box-shadow: 0 2px 6px rgba(37, 99, 235, 0.35);
        }
        .online-pill.active .online-pill-badge {
            background: rgba(255, 255, 255, 0.25);
            color: #ffffff;
        }
        .online-pill-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 20px;
            height: 20px;
            padding: 0 6px;
            border-radius: 10px;
            font-size: 11px;
            font-weight: 700;
            background: #f1f5f9;
            color: #475569;
        }
        .badge-orange { background: #ffedd5; color: #ea580c; }
        .badge-blue { background: #dbeafe; color: #2563eb; }
        .badge-cyan { background: #cffafe; color: #0891b2; }
        .badge-green { background: #dcfce7; color: #16a34a; }
        .badge-red { background: #fee2e2; color: #dc2626; }
        .badge-dark { background: #334155; color: #ffffff; }

        /* Global Search Bar */
        .global-search-bar {
            display: flex;
            align-items: stretch;
            margin-bottom: 12px;
            border-radius: 8px;
            overflow: hidden;
            border: 1px solid #2563eb;
            box-shadow: 0 1px 3px rgba(37,99,235,0.1);
        }
        .global-search-label {
            background: #2563eb;
            color: #ffffff;
            font-weight: 700;
            font-size: 12.5px;
            padding: 10px 16px;
            display: flex;
            align-items: center;
            gap: 8px;
            white-space: nowrap;
        }
        .global-search-input {
            flex: 1;
            border: none;
            padding: 10px 16px;
            font-size: 13px;
            outline: none;
            background: #ffffff;
        }
        .global-search-btn {
            background: #2563eb;
            color: #ffffff;
            border: none;
            padding: 10px 22px;
            font-weight: 700;
            font-size: 13px;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 6px;
            transition: background 0.2s;
        }
        .global-search-btn:hover {
            background: #1d4ed8;
        }

        /* Actions Bar */
        .online-actions-bar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
            margin-bottom: 14px;
        }
        .btn-action-slate {
            background: #475569;
            color: #ffffff;
            font-weight: 600;
            font-size: 12.5px;
            padding: 8px 14px;
            border-radius: 6px;
            border: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-action-slate:hover { background: #334155; color: #ffffff; }
        .btn-action-blue {
            background: #2563eb;
            color: #ffffff;
            font-weight: 600;
            font-size: 12.5px;
            padding: 8px 14px;
            border-radius: 6px;
            border: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            cursor: pointer;
            transition: all 0.2s;
        }
        .btn-action-blue:hover { background: #1d4ed8; color: #ffffff; }
        .btn-action-blue.active {
            background: #059669;
            box-shadow: 0 0 0 2px #a7f3d0;
        }
        .btn-action-cyan {
            background: #06b6d4;
            color: #ffffff;
            font-weight: 600;
            font-size: 12.5px;
            padding: 8px 14px;
            border-radius: 6px;
            border: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-action-cyan:hover { background: #0891b2; color: #ffffff; }
        .btn-action-orange {
            background: #f97316;
            color: #ffffff;
            font-weight: 600;
            font-size: 12.5px;
            padding: 8px 14px;
            border-radius: 6px;
            border: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-action-orange:hover { background: #ea580c; color: #ffffff; }
        .btn-action-green {
            background: #10b981;
            color: #ffffff;
            font-weight: 600;
            font-size: 12.5px;
            padding: 8px 14px;
            border-radius: 6px;
            border: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-action-green:hover { background: #059669; color: #ffffff; }
        .btn-action-purple {
            background: #6366f1;
            color: #ffffff;
            font-weight: 600;
            font-size: 12.5px;
            padding: 8px 14px;
            border-radius: 6px;
            border: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-action-purple:hover { background: #4f46e5; color: #ffffff; }
        .btn-action-indigo {
            background: #4f46e5;
            color: #ffffff;
            font-weight: 600;
            font-size: 12.5px;
            padding: 8px 14px;
            border-radius: 6px;
            border: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-action-indigo:hover { background: #4338ca; color: #ffffff; }
        .btn-action-excel {
            background: #10b981;
            color: #ffffff;
            font-weight: 600;
            font-size: 12.5px;
            padding: 8px 14px;
            border-radius: 6px;
            border: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            cursor: pointer;
            transition: all 0.2s;
            text-decoration: none;
        }
        .btn-action-excel:hover { background: #059669; color: #ffffff; }

        /* Royal Blue Table Header */
        .table thead.royal-header th {
            background: #0a3d91 !important;
            color: #ffffff !important;
            font-weight: 700;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border: 1px solid #1e40af !important;
            padding: 12px 10px;
            vertical-align: middle;
        }
    </style>
@endpush
@section('content')
    <div class="row">
        <div class="col-lg-12">
            <div class="card m-b-30 card_style">
                <div class="card-body">
                    @if (session('success'))
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <strong><i class="feather icon-check-circle mr-1"></i> {{ __('Success') }}:</strong> {{ session('success') }}
                            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                    @endif
                    @if (session('info'))
                        <div class="alert alert-info alert-dismissible fade show" role="alert">
                            <strong><i class="feather icon-info mr-1"></i> {{ __('Info') }}:</strong> {{ session('info') }}
                            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                    @endif
                    {{-- Carousel Status Filter Tabs matching Screenshot 2 & 3 --}}
                    @php
                        $curStatus = $status ?? 'all';
                        $counts = $statusCounts ?? [];
                    @endphp
                    <div class="online-carousel-wrapper">
                        <button type="button" class="online-carousel-nav" id="scrollOnlinePillsLeft" title="Scroll Left">
                            <i class="feather icon-chevron-left"></i>
                        </button>

                        <div class="online-pills-track" id="onlinePillsTrack">
                            <a href="{{ request()->fullUrlWithQuery(['status' => 'processing']) }}"
                               class="online-pill {{ $curStatus === 'processing' ? 'active' : '' }}">
                                <i class="feather icon-clock text-warning"></i>
                                <span>Processing</span>
                                <span class="online-pill-badge badge-orange">{{ $counts['processing'] ?? 0 }}</span>
                            </a>
                            <a href="{{ request()->fullUrlWithQuery(['status' => 'rts']) }}"
                               class="online-pill {{ $curStatus === 'rts' ? 'active' : '' }}">
                                <i class="feather icon-box text-cyan"></i>
                                <span>RTS</span>
                                <span class="online-pill-badge badge-cyan">{{ $counts['rts'] ?? 0 }}</span>
                            </a>
                            <a href="{{ request()->fullUrlWithQuery(['status' => 'in_review']) }}"
                               class="online-pill {{ $curStatus === 'in_review' ? 'active' : '' }}">
                                <i class="feather icon-eye text-primary"></i>
                                <span>In Review</span>
                                <span class="online-pill-badge badge-blue">{{ $counts['in_review'] ?? 0 }}</span>
                            </a>
                            <a href="{{ request()->fullUrlWithQuery(['status' => 'pending_courier']) }}"
                               class="online-pill {{ in_array($curStatus, ['pending_courier', 'pending']) ? 'active' : '' }}">
                                <i class="feather icon-clock text-warning"></i>
                                <span>Pending (Courier)</span>
                                <span class="online-pill-badge badge-orange">{{ $counts['pending_courier'] ?? $counts['pending'] ?? 0 }}</span>
                            </a>
                            <a href="{{ request()->fullUrlWithQuery(['status' => 'in_transit']) }}"
                               class="online-pill {{ $curStatus === 'in_transit' ? 'active' : '' }}">
                                <i class="feather icon-truck text-info"></i>
                                <span>In Transit</span>
                                <span class="online-pill-badge badge-cyan">{{ $counts['in_transit'] ?? 0 }}</span>
                            </a>
                            <a href="{{ request()->fullUrlWithQuery(['status' => 'all_in_courier']) }}"
                               class="online-pill {{ in_array($curStatus, ['all_in_courier', 'in_courier']) ? 'active' : '' }}">
                                <i class="feather icon-send text-info"></i>
                                <span>All in Courier</span>
                                <span class="online-pill-badge badge-cyan">{{ $counts['all_in_courier'] ?? $counts['in_courier'] ?? 0 }}</span>
                            </a>
                            <a href="{{ request()->fullUrlWithQuery(['status' => 'on_hold']) }}"
                               class="online-pill {{ $curStatus === 'on_hold' ? 'active' : '' }}">
                                <i class="feather icon-pause text-secondary"></i>
                                <span>On Hold</span>
                                <span class="online-pill-badge badge-dark">{{ $counts['on_hold'] ?? 0 }}</span>
                            </a>
                            <a href="{{ request()->fullUrlWithQuery(['status' => 'delivered']) }}"
                               class="online-pill {{ $curStatus === 'delivered' ? 'active' : '' }}">
                                <i class="feather icon-check-circle text-success"></i>
                                <span>Delivered</span>
                                <span class="online-pill-badge badge-green">{{ $counts['delivered'] ?? 0 }}</span>
                            </a>
                            <a href="{{ request()->fullUrlWithQuery(['status' => 'partial']) }}"
                               class="online-pill {{ $curStatus === 'partial' ? 'active' : '' }}">
                                <i class="feather icon-pie-chart text-teal"></i>
                                <span>Partial Delivered</span>
                                <span class="online-pill-badge badge-cyan">{{ $counts['partial'] ?? 0 }}</span>
                            </a>
                            <a href="{{ request()->fullUrlWithQuery(['status' => 'pending_return']) }}"
                               class="online-pill {{ $curStatus === 'pending_return' ? 'active' : '' }}">
                                <i class="feather icon-clock text-warning"></i>
                                <span>Pending Return</span>
                                <span class="online-pill-badge badge-orange">{{ $counts['pending_return'] ?? 0 }}</span>
                            </a>
                            <a href="{{ request()->fullUrlWithQuery(['status' => 'returned']) }}"
                               class="online-pill {{ $curStatus === 'returned' ? 'active' : '' }}">
                                <i class="feather icon-rotate-ccw text-danger"></i>
                                <span>Returned</span>
                                <span class="online-pill-badge badge-red">{{ $counts['returned'] ?? 0 }}</span>
                            </a>
                            <a href="{{ request()->fullUrlWithQuery(['status' => 'cancelled']) }}"
                               class="online-pill {{ $curStatus === 'cancelled' ? 'active' : '' }}">
                                <i class="feather icon-x-circle text-dark"></i>
                                <span>Cancelled</span>
                                <span class="online-pill-badge badge-dark">{{ $counts['cancelled'] ?? 0 }}</span>
                            </a>
                            <a href="{{ request()->fullUrlWithQuery(['status' => 'all']) }}"
                               class="online-pill {{ $curStatus === 'all' ? 'active' : '' }}">
                                <i class="feather icon-layers"></i>
                                <span>All Orders</span>
                                <span class="online-pill-badge badge-blue">{{ $counts['all'] ?? 0 }}</span>
                            </a>
                            <a href="{{ request()->fullUrlWithQuery(['status' => 'woocommerce']) }}"
                               class="online-pill {{ $curStatus === 'woocommerce' ? 'active' : '' }}">
                                <i class="feather icon-globe text-info"></i>
                                <span>WooCommerce Orders</span>
                                <span class="online-pill-badge badge-cyan">{{ $counts['woocommerce'] ?? 0 }}</span>
                            </a>
                        </div>

                        <button type="button" class="online-carousel-nav" id="scrollOnlinePillsRight" title="Scroll Right">
                            <i class="feather icon-chevron-right"></i>
                        </button>
                    </div>

                    <form action="{{ route('invoice.online.sale') }}" method="GET" id="onlineFilterForm">
                        <input type="hidden" name="status" value="{{ $curStatus }}">

                        {{-- Global Search Bar --}}
                        <div class="global-search-bar">
                            <div class="global-search-label">
                                <i class="feather icon-bar-chart-2"></i>
                                <span>Global Search / Scan Barcode</span>
                            </div>
                            <input type="text" name="barcode" value="{{ $barcode ?? ($invoice_no ?? '') }}"
                                   class="global-search-input barcode-filter-input" data-barcode-input
                                   placeholder="Scan Barcode / SKU or Search by Customer Name, Phone, Invoice No (WC-15845), Product Name, Consignment ID...">
                            <button type="submit" class="global-search-btn">
                                <i class="feather icon-search"></i>
                                <span>Search</span>
                            </button>
                        </div>

                        {{-- Filter Row --}}
                        @php
                            $customers = App\Models\Customer::get();
                            $products = App\Models\Product::get();
                            $categories = $allCategory ?? App\Models\Category::orderBy('name', 'asc')->get();
                            $suppliers = $allSupplier ?? App\Models\Supplier::orderBy('name', 'asc')->get();
                        @endphp
                        <div class="row align-items-center mb-3">
                            <div class="col-xl-2 col-lg-3 col-md-4 col-sm-6 mb-2">
                                <input type="date" class="form-control" name="startDate" value="{{ $startDate }}" placeholder="mm/dd/yyyy" style="height: 38px;" />
                            </div>
                            <div class="col-xl-2 col-lg-3 col-md-4 col-sm-6 mb-2">
                                <input type="date" class="form-control" name="endDate" value="{{ $endDate }}" placeholder="mm/dd/yyyy" style="height: 38px;" />
                            </div>
                            <div class="col-xl-2 col-lg-3 col-md-4 col-sm-6 mb-2">
                                <input type="text" class="form-control" name="invoice_no" value="{{ $invoice_no ?? '' }}" placeholder="Invoice No" style="height: 38px;" />
                            </div>
                            <div class="col-xl-2 col-lg-3 col-md-4 col-sm-6 mb-2">
                                <select name="product_id" class="form-control select2" style="height: 38px;">
                                    <option value="">Select Product</option>
                                    @foreach ($products as $item)
                                        <option value="{{ $item->id }}" {{ $product_id == $item->id ? 'selected' : '' }}>
                                            {{ $item->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-xl-2 col-lg-3 col-md-4 col-sm-6 mb-2">
                                <select name="category_id" class="form-control select2" style="height: 38px;">
                                    <option value="">Select Category</option>
                                    @foreach ($categories as $cat)
                                        <option value="{{ $cat->id }}" {{ ($category_id ?? '') == $cat->id ? 'selected' : '' }}>
                                            {{ $cat->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-xl-2 col-lg-3 col-md-4 col-sm-6 mb-2">
                                <select name="supplier_id" class="form-control select2" style="height: 38px;">
                                    <option value="">Select Supplier</option>
                                    @foreach ($suppliers as $sup)
                                        <option value="{{ $sup->id }}" {{ ($supplier_id ?? '') == $sup->id ? 'selected' : '' }}>
                                            {{ $sup->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-xl-3 col-lg-4 col-md-4 col-sm-6 mb-2">
                                <select name="customer_id" class="form-control select2" style="height: 38px;">
                                    <option value="">Select Customer</option>
                                    @foreach ($customers as $item)
                                        <option value="{{ $item->id }}" {{ $customer_id == $item->id ? 'selected' : '' }}>
                                            {{ $item->name }} {{ $item->phone }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-xl-3 col-lg-4 col-md-4 col-sm-6 mb-2">
                                <select name="order_source" class="form-control" style="height: 38px; font-weight: 600; border-radius: 4px;">
                                    <option value="all" {{ ($order_source ?? 'all') == 'all' ? 'selected' : '' }}>All (Website + Manual)</option>
                                    <option value="website" {{ ($order_source ?? '') == 'website' ? 'selected' : '' }}>Website Orders</option>
                                    <option value="manual" {{ ($order_source ?? '') == 'manual' ? 'selected' : '' }}>Manual Orders (Online POS)</option>
                                </select>
                            </div>
                            <div class="col-xl-2 col-lg-4 col-md-4 col-sm-12 mb-2 d-flex" style="gap: 6px;">
                                <button type="submit" class="btn btn-primary font-weight-bold flex-fill" style="height: 38px;">
                                    Search
                                </button>
                                <a href="{{ route('invoice.online.sale', ['status' => $curStatus]) }}" class="btn btn-secondary font-weight-bold d-flex align-items-center justify-content-center" style="height: 38px; padding: 0 12px;" title="Reset Filters">
                                    Reset
                                </a>
                            </div>
                        </div>

                        {{-- Action Buttons Bar matching Screenshot 2 & 3 --}}
                        <div class="online-actions-bar">
                            <button type="button" id="btnDirectSelectAllStatus" class="btn-action-blue" onclick="toggleSelectAllStatusDirectly()" title="Select all {{ $totalMatchingCount ?? $invoices->total() }} orders in this status">
                                <i class="feather icon-check-square"></i>
                                <span id="directSelectAllBtnText">Select All ({{ $totalMatchingCount ?? $invoices->total() }})</span>
                            </button>

                            <div class="dropdown d-inline-block">
                                <button type="button" class="btn-action-slate dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                    <i class="feather icon-edit-2"></i>
                                    <span>Bulk Change Status</span>
                                </button>
                                <div class="dropdown-menu">
                                    <h6 class="dropdown-header text-uppercase font-weight-bold text-muted small">Change Selected To:</h6>
                                    <a class="dropdown-item" href="javascript:void(0);" onclick="performBulkStatusChange('processing')">
                                        <i class="feather icon-clock text-warning mr-2"></i> Processing
                                    </a>
                                    <a class="dropdown-item" href="javascript:void(0);" onclick="performBulkStatusChange('rts')">
                                        <i class="feather icon-box text-info mr-2"></i> RTS (Ready to Ship)
                                    </a>
                                    <a class="dropdown-item" href="javascript:void(0);" onclick="performBulkStatusChange('in_courier')">
                                        <i class="feather icon-send text-primary mr-2"></i> All in Courier (Send to Courier)
                                    </a>
                                    <a class="dropdown-item" href="javascript:void(0);" onclick="performBulkStatusChange('in_review')">
                                        <i class="feather icon-eye text-primary mr-2"></i> In Review
                                    </a>
                                    <a class="dropdown-item" href="javascript:void(0);" onclick="performBulkStatusChange('on_hold')">
                                        <i class="feather icon-pause text-secondary mr-2"></i> On Hold
                                    </a>
                                    <a class="dropdown-item" href="javascript:void(0);" onclick="performBulkStatusChange('delivered')">
                                        <i class="feather icon-check-circle text-success mr-2"></i> Delivered
                                    </a>
                                    <a class="dropdown-item" href="javascript:void(0);" onclick="performBulkStatusChange('partial')">
                                        <i class="feather icon-pie-chart text-teal mr-2"></i> Partial Delivered
                                    </a>
                                    <div class="dropdown-divider"></div>
                                    <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="performBulkStatusChange('returned')">
                                        <i class="feather icon-rotate-ccw mr-2"></i> Returned (Status Only)
                                    </a>
                                    <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="performBulkStatusChange('cancelled')">
                                        <i class="feather icon-x-circle mr-2"></i> Cancelled (Status Only)
                                    </a>
                                </div>
                            </div>

                            <button type="button" class="btn-action-cyan" onclick="syncCourierStatus()" title="Sync Courier Status">
                                <i class="feather icon-refresh-cw"></i>
                                <span>Sync Courier Status</span>
                            </button>

                            <button type="button" class="btn-action-orange" onclick="sendSelectedToCourier()" title="Send Selected to Courier">
                                <i class="feather icon-send"></i>
                                <span>Send Selected to Courier</span>
                            </button>

                            <button type="button" class="btn-action-green" onclick="openClearDuesModal()" title="Clear Selected Dues">
                                <i class="feather icon-check-circle"></i>
                                <span>Clear Selected Dues</span>
                            </button>

                            <button type="button" class="btn-action-purple" onclick="printSelectedInvoices()">
                                <i class="feather icon-printer"></i>
                                <span>Print Label</span>
                            </button>

                            <a href="" class="btn-action-indigo" onclick="window.print()">
                                <i class="feather icon-printer"></i>
                                <span>Print</span>
                            </a>

                            <a href="javascript:void(0);" class="btn-action-excel" onclick="downloadOnlineSaleExcel()" title="{{ __('Download Excel for Filtered / Selected Invoices') }}">
                                <i class="feather icon-download"></i>
                                <span>Excel</span>
                            </a>
                        </div>
                    </form>

                    <!-- Modal for Clear Selected Dues -->
                    <div class="modal fade" id="clearDuesModal" tabindex="-1" role="dialog" aria-labelledby="clearDuesModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered" role="document">
                            <div class="modal-content">
                                <div class="modal-header bg-primary text-white">
                                    <h5 class="modal-title text-white" id="clearDuesModalLabel">
                                        <i class="feather icon-dollar-sign mr-1"></i> {{ __('Clear Due for Selected Invoices') }}
                                    </h5>
                                    <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                                        <span aria-hidden="true">&times;</span>
                                    </button>
                                </div>
                                <form action="{{ route('invoice.online.clear-selected-dues') }}" method="POST">
                                    @csrf
                                    <input type="hidden" name="invoice_ids" id="selectedInvoiceIdsInput">
                                    <input type="hidden" name="select_all_pages" id="modalSelectAllPagesInput" value="0">
                                    <input type="hidden" name="filter_status" value="{{ $curStatus }}">
                                    <input type="hidden" name="startDate" value="{{ $startDate }}">
                                    <input type="hidden" name="endDate" value="{{ $endDate }}">
                                    <input type="hidden" name="customer_id" value="{{ $customer_id }}">
                                    <input type="hidden" name="product_id" value="{{ $product_id }}">
                                    <input type="hidden" name="category_id" value="{{ $category_id ?? '' }}">
                                    <input type="hidden" name="supplier_id" value="{{ $supplier_id ?? '' }}">
                                    <input type="hidden" name="platform_id" value="{{ $platform_id }}">
                                    <input type="hidden" name="order_source" value="{{ $order_source ?? 'all' }}">
                                    <input type="hidden" name="invoice_no" value="{{ $invoice_no ?? '' }}">
                                    <input type="hidden" name="barcode" value="{{ $barcode ?? ($invoice_no ?? '') }}">
                                    <div class="modal-body text-left">
                                        <div class="alert alert-info py-2 px-3 mb-3" style="border-radius: 6px;">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <span><i class="feather icon-check-square mr-1"></i> {{ __('Selected Invoices') }}: <strong id="modalSelectedCount">0</strong></span>
                                                <span>{{ __('Total Due') }}: <strong id="modalTotalDue" class="text-danger font-weight-bold">TK 0.00</strong></span>
                                            </div>
                                        </div>

                                        <div class="form-group mb-3">
                                            <label for="modalBankId" class="font-weight-bold text-dark">{{ __('Select Deposit Bank / Payment Account') }} <span class="text-danger">*</span></label>
                                            <select name="bank_id" id="modalBankId" class="form-control" required style="height: 42px;">
                                                @if(isset($bankAccounts))
                                                    @foreach ($bankAccounts as $account)
                                                        <option value="{{ $account->id }}">
                                                            {{ $account->bank_name }} @if(!empty($account->account_number))({{ $account->account_number }})@endif
                                                        </option>
                                                    @endforeach
                                                @endif
                                            </select>
                                        </div>

                                        <div class="form-group mb-3">
                                            <label for="modalPaymentDate" class="font-weight-bold text-dark">{{ __('Payment Date') }} <span class="text-danger">*</span></label>
                                            <input type="date" name="payment_date" id="modalPaymentDate" class="form-control" value="{{ date('Y-m-d') }}" required style="height: 42px;">
                                        </div>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary" data-dismiss="modal">{{ __('Cancel') }}</button>
                                        <button type="submit" class="btn btn-success font-weight-bold">
                                            <i class="feather icon-check-circle mr-1"></i> {{ __('Confirm Due Payment') }}
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    <!-- Smart Banner for Selecting All Across Pages -->
                    <div id="selectAllAcrossPagesBanner" class="alert py-2 px-3 mb-2" style="display: none; border-radius: 8px; font-size: 13.5px; background: #eff6ff; border: 1px solid #bfdbfe; color: #1e40af;">
                        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                            <div class="d-flex align-items-center flex-wrap">
                                <i class="feather icon-info mr-2 text-primary" style="font-size: 16px;"></i>
                                <span id="selectAllBannerCurrentPageMsg">
                                    এই পেজের <strong>{{ $invoices->count() }}</strong> টি অর্ডার সিলেক্ট করা হয়েছে।
                                </span>
                                @if(($totalMatchingCount ?? $invoices->total()) > $invoices->count())
                                <a href="javascript:void(0);" id="btnSelectAllAcrossPages" class="font-weight-bold ml-2 text-primary" style="text-decoration: underline; cursor: pointer;" onclick="selectAllAcrossPages(true)">
                                    👉 "{{ ucwords(str_replace('_', ' ', $curStatus ?? 'All')) }}" স্ট্যাটাসের সব <strong>{{ $totalMatchingCount ?? $invoices->total() }}</strong> টি অর্ডার সিলেক্ট করুন
                                </a>
                                @endif
                                <span id="selectAllBannerAllPagesMsg" style="display: none;" class="font-weight-bold text-success ml-1">
                                    🎉 "{{ ucwords(str_replace('_', ' ', $curStatus ?? 'All')) }}" স্ট্যাটাসের সব <strong>{{ $totalMatchingCount ?? $invoices->total() }}</strong> টি অর্ডার সিলেক্ট করা হয়েছে (All Selected Across Pages)!
                                </span>
                            </div>
                            <a href="javascript:void(0);" id="btnClearAllPagesSelection" class="text-danger font-weight-bold ml-3" style="text-decoration: underline; font-size: 12.5px; cursor: pointer;" onclick="clearAllPagesSelection()">
                                <i class="feather icon-x-circle mr-1"></i> সিলেকশন বাতিল করুন (Clear)
                            </a>
                        </div>
                    </div>

                    <!-- Mobile Scroll Hint -->
                    <div class="d-flex d-md-none align-items-center justify-content-between p-2 mb-2 rounded bg-light border text-muted" style="font-size: 11.5px;">
                        <span><i class="feather icon-chevrons-right text-primary mr-1"></i> ডানে স্ক্রোল করে সব কলাম ও অ্যাকশন বাটন দেখুন</span>
                        <span class="badge badge-primary font-weight-bold">Swipe 👉</span>
                    </div>

                    <!-- Persistent Courier Dispatch Error / Partial-Success Alert -->
                    <div id="courierDispatchAlert" class="alert alert-danger alert-dismissible fade show d-none mt-2 mb-2" role="alert" style="border-left: 4px solid #dc2626; border-radius: 8px;">
                        <div class="d-flex align-items-start justify-content-between">
                            <div>
                                <strong id="courierDispatchAlertTitle" class="d-block mb-1">Courier Dispatch Failed</strong>
                                <ul id="courierDispatchAlertList" class="mb-0 pl-3" style="font-size: 13px;"></ul>
                                <div id="courierDispatchReloadWrap" class="mt-2 d-none">
                                    <button type="button" class="btn btn-xs btn-outline-danger font-weight-bold" onclick="location.reload()">
                                        <i class="feather icon-refresh-cw mr-1"></i> Reload List
                                    </button>
                                </div>
                            </div>
                            <button type="button" class="close" onclick="document.getElementById('courierDispatchAlert').classList.add('d-none')" aria-label="Close">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                    </div>

                    <div class="table-responsive online-table-responsive mt-2">
                        <table id="datatable-buttons" class="table table-bordered w-100" style="width: 100% !important; min-width: 1350px !important;">
                            <thead class="royal-header">
                                <tr class="text-center">
                                    <th style="width: 36px;"><input type="checkbox" id="selectAll"></th>
                                    <th>#SL</th>
                                    <th>Date</th>
                                    <th>Invoice No</th>
                                    <th>Customer</th>
                                    <th>Product Item(S)</th>
                                    <th>Total Amount</th>
                                    <th>Total Paid</th>
                                    <th>Total Due</th>
                                    <th>Return Amount</th>
                                    <th>Consignment ID</th>
                                    <th>Courier Status</th>
                                    <th>Create By</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @php
                                    $total_paid = 0;
                                    $total_amt = 0;
                                    $total_due = 0;
                                @endphp
                                @forelse($invoices as $key => $data)
                                    @php
                                        $total_paid += $data->total_paid;
                                        $total_amt += $data->total_amount;
                                        $total_due += $data->total_due;
                                        $inv_items = App\Models\InvoiceItem::where('invoice_id', $data->id)->get();
                                    @endphp
                                    <tr class="text-center">
                                        <td class="table_data_style_left">
                                            <input type="checkbox" class="invoiceCheckbox" value="{{ $data->id }}">
                                        </td>
                                        <td>{{ $key + 1 }}</td>
                                        <td>
                                            {{ $data->date }}
                                            @if($data->created_at)
                                                <br><small class="text-muted" style="font-size: 11px;">{{ date('h:i A', strtotime($data->created_at)) }}</small>
                                            @endif
                                        </td>
                                        <td>
                                            <a href="javascript:void(0);" data-toggle="modal" data-target="#detailsModal-{{ $data->id }}" class="font-weight-bold text-primary" style="font-size: 13px;">{{ $data->invoice_no }}</a>
                                            @if($data->created_at)
                                                <br><small class="text-muted" style="font-size: 11px;"><i class="feather icon-clock"></i> {{ date('h:i A', strtotime($data->created_at)) }}</small>
                                            @endif
                                        </td>
                                        <td>
                                            <div class="font-weight-bold text-dark d-flex align-items-center justify-content-center flex-wrap" style="gap: 4px;">
                                                @if($data->isWebsiteOrder())
                                                    <span class="badge" style="background: linear-gradient(135deg, #2563eb, #1d4ed8); color: #fff; font-size: 10px; font-weight: 700; padding: 2px 6px; border-radius: 4px; box-shadow: 0 1px 2px rgba(37,99,235,0.2);" title="{{ __('Website Customer') }}">
                                                        <i class="feather icon-globe mr-1" style="font-size: 9px;"></i>Web
                                                    </span>
                                                @endif
                                                <span>{{ $data->customer->name }}</span>
                                            </div>
                                            @if(!empty($data->customer->phone))
                                                @php
                                                    $cPhone = preg_replace('/[^\d]/', '', strtr((string) $data->customer->phone, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']));
                                                    $normPhone = (strlen($cPhone) === 13 && str_starts_with($cPhone, '8801')) ? substr($cPhone, 2) : $cPhone;
                                                    $isPhoneValid11 = (bool) preg_match('/^01[3-9][0-9]{8}$/', $normPhone);
                                                    $waPhone = str_starts_with($normPhone, '0') ? '88' . $normPhone : $normPhone;
                                                @endphp
                                                <div class="small mt-1 d-flex align-items-center justify-content-center">
                                                    <a href="https://wa.me/{{ $waPhone }}" target="_blank" class="text-success mr-1" title="Chat on WhatsApp">
                                                        <i class="fa-brands fa-whatsapp"></i>
                                                    </a>
                                                    <span class="{{ $isPhoneValid11 ? '' : 'text-danger font-weight-bold' }}">{{ $data->customer->phone }}</span>
                                                </div>
                                                @if(!$isPhoneValid11)
                                                    <div class="mt-1">
                                                        @if(check_permission('invoice.edit'))
                                                            <a href="{{ route('inv.edit', $data->id) }}?from=online" class="badge badge-danger" style="font-size: 9.5px; padding: 2px 6px;" title="{{ __('Click to fix customer phone number') }}">
                                                                <i class="feather icon-alert-triangle mr-1"></i> {{ __('Invalid Phone (not 11 digits) — Edit') }}
                                                            </a>
                                                        @else
                                                            <span class="badge badge-danger" style="font-size: 9.5px; padding: 2px 6px;">
                                                                <i class="feather icon-alert-triangle mr-1"></i> {{ __('Invalid Phone (not 11 digits)') }}
                                                            </span>
                                                        @endif
                                                    </div>
                                                @endif
                                                <button type="button" class="btn btn-xs mt-1" style="font-size:10px; border-radius:12px; padding:1px 8px; border:1px solid #06b6d4; color:#0891b2; background:#f0fdfa; cursor: pointer;" onclick="openCustomerFraudModal('{{ $data->customer->phone }}', '{{ addslashes($data->customer->name) }}')" title="{{ __('View Courier Delivery Rating & Fraud Check') }}">
                                                    <i class="feather icon-shield mr-1"></i> Courier Rating
                                                </button>
                                            @endif
                                        </td>
                                        <td>
                                            @foreach ($inv_items as $item)
                                                <div class="font-weight-bold mb-1" style="font-size: 12px;">
                                                    {{ $item->product?->name }}
                                                    @if (env('APP_SC') == 'yes' && $item->product_variation)
                                                        <span class="text-muted">({{ $item->product_variation?->size?->size }}-{{ $item->product_variation?->color?->color }})</span>
                                                    @endif
                                                    @if ($item->is_return == 1)
                                                        <span class="badge bg-danger text-white">Return</span>
                                                    @elseif ((float)($item->rtn_main ?? 0) > 0)
                                                        <span class="badge bg-warning text-dark">Partial Return (x{{ (float)$item->rtn_main }})</span>
                                                    @endif
                                                </div>
                                            @endforeach
                                        </td>
                                        <td class="font-weight-bold">{{ number_format($data->total_amount, 2) }}</td>
                                        <td>{{ number_format($data->total_paid, 2) }}</td>
                                        <td class="invoice-due-val text-danger font-weight-bold">{{ number_format($data->total_due, 2) }}</td>
                                        <td>{{ number_format($data->return_amount ?? 0, 2) }}</td>
                                        <td>
                                            @if(!empty($data->consignment_id))
                                                <span class="badge bg-primary text-white px-2 py-1" style="font-size: 11px; font-family: monospace;">{{ $data->consignment_id }}</span>
                                                <div class="small text-muted mt-1">{{ $data->courier_type ?? 'Steadfast' }}</div>
                                            @else
                                                <button type="button" class="btn btn-sm text-white" style="background:#f97316; font-size:11px; font-weight:700; border-radius:6px; padding:4px 8px;" onclick="sendSingleToCourier({{ $data->id }}, this)">
                                                    <i class="feather icon-send mr-1"></i> Send to {{ str_contains(strtolower($data->courier_type ?? ''), 'pathao') ? 'Pathao' : 'Stead Fast' }}
                                                </button>
                                            @endif
                                        </td>
                                        <td>
                                            @php
                                                $cStatus = strtolower(trim($data->order_status ?? 'pending'));
                                                $badgeBg = '#ffedd5';
                                                $badgeColor = '#c2410c';
                                                $badgeIcon = 'feather icon-clock';
                                                if (str_contains($cStatus, 'partial')) {
                                                    $badgeBg = '#ccfbf1';
                                                    $badgeColor = '#0f766e';
                                                    $badgeIcon = 'feather icon-pie-chart';
                                                } elseif (str_contains($cStatus, 'deliver')) {
                                                    $badgeBg = '#dcfce7';
                                                    $badgeColor = '#16a34a';
                                                    $badgeIcon = 'feather icon-check-circle';
                                                } elseif (str_contains($cStatus, 'return')) {
                                                    $badgeBg = '#fee2e2';
                                                    $badgeColor = '#dc2626';
                                                    $badgeIcon = 'feather icon-rotate-ccw';
                                                } elseif (str_contains($cStatus, 'transit') || str_contains($cStatus, 'ship')) {
                                                    $badgeBg = '#e0f2fe';
                                                    $badgeColor = '#0284c7';
                                                    $badgeIcon = 'feather icon-truck';
                                                }
                                            @endphp
                                            <span class="badge" style="background:{{ $badgeBg }}; color:{{ $badgeColor }}; font-size:11px; font-weight:700; padding:4px 8px; border-radius:6px;" id="courierStatusBadge-{{ $data->id }}">
                                                <i class="{{ $badgeIcon }} mr-1"></i> {{ ucfirst(str_replace('_', ' ', $data->order_status ?? 'Pending')) }}
                                            </span>
                                            @if(!empty($data->consignment_id))
                                                <button type="button" class="btn btn-xs btn-outline-info ml-1" style="font-size: 10px; padding: 2px 6px; border-radius: 4px;" onclick="syncSingleInvoice({{ $data->id }})" title="Sync Live Status from Steadfast">
                                                    <i class="feather icon-refresh-cw" id="syncIcon-{{ $data->id }}"></i>
                                                </button>
                                                <a href="{{ route('courier.tracking', ['consignment_id' => $data->consignment_id]) }}" target="_blank" class="btn btn-xs btn-light border ml-1" style="font-size: 10px; padding: 2px 6px; border-radius: 4px;" title="View Tracking Details">
                                                    <i class="feather icon-external-link"></i>
                                                </a>
                                            @endif
                                            <div class="mt-1">
                                                <button type="button" class="btn btn-xs btn-light border" style="font-size:10px; padding:2px 6px;" onclick="viewOrderNote({{ $data->id }}, '{{ addslashes($data->note ?? '') }}')">
                                                    <i class="feather icon-file-text text-muted"></i> View Note
                                                </button>
                                            </div>
                                        </td>
                                        <td>{{ $data->user->name ?? 'Admin' }}</td>
                                        <td class="table_data_style_right text-center" style="white-space: nowrap;">
                                            <div class="d-inline-flex align-items-center justify-content-center" style="gap: 4px;">
                                                <button type="button" class="btn btn-sm" style="background:#f59e0b; color:#fff; font-size:11px; font-weight:700; padding:4px 8px; border-radius:6px;" onclick="viewOrderNote({{ $data->id }}, '{{ addslashes($data->note ?? '') }}')" title="Note">
                                                    <i class="feather icon-file-text mr-1"></i> Note
                                                </button>
                                                <button type="button" class="btn btn-sm text-white" style="background:#06b6d4; font-size:11px; padding:4px 8px; border-radius:6px;" data-toggle="modal" data-target="#detailsModal-{{ $data->id }}" title="{{ __('Quick View') }}">
                                                    <i class="feather icon-eye"></i>
                                                </button>
                                                <div class="dropdown d-inline-block">
                                                    <button class="btn btn-secondary btn-sm dropdown-toggle" type="button"
                                                        id="dropdownMenuButton-{{ $data->id }}" data-toggle="dropdown" data-display="static" data-boundary="window" style="font-size:11px; padding:4px 8px;">
                                                        Action
                                                    </button>
                                                    <div class="dropdown-menu dropdown-menu-right" aria-labelledby="dropdownMenuButton-{{ $data->id }}">
                                                        <a class="dropdown-item" href="javascript:void(0);" onclick="changeSingleOrderStatus({{ $data->id }}, 'rts')">
                                                            <i class="feather icon-box text-info mr-2"></i> Mark as RTS
                                                        </a>
                                                        <a class="dropdown-item" href="javascript:void(0);" onclick="changeSingleOrderStatus({{ $data->id }}, 'in_courier')">
                                                            <i class="feather icon-send text-primary mr-2"></i> Mark as In Courier (Send to Courier)
                                                        </a>
                                                        <a class="dropdown-item" href="javascript:void(0);" onclick="changeSingleOrderStatus({{ $data->id }}, 'delivered')">
                                                            <i class="feather icon-check-circle text-success mr-2"></i> Mark as Delivered
                                                        </a>
                                                        <a class="dropdown-item" href="javascript:void(0);" onclick="changeSingleOrderStatus({{ $data->id }}, 'partial')">
                                                            <i class="feather icon-pie-chart text-teal mr-2"></i> Mark as Partial Delivered
                                                        </a>
                                                        <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="changeSingleOrderStatus({{ $data->id }}, 'returned')">
                                                            <i class="feather icon-rotate-ccw mr-2"></i> Mark as Returned (Status Only)
                                                        </a>
                                                        <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="changeSingleOrderStatus({{ $data->id }}, 'cancelled')">
                                                            <i class="feather icon-x-circle mr-2"></i> Mark as Cancelled (Status Only)
                                                        </a>
                                                        <div class="dropdown-divider"></div>
                                                        @if (check_permission('invoice.edit'))
                                                            <a class="dropdown-item text-primary font-weight-bold" href="{{ route('inv.edit', $data->id) }}?from=online">
                                                                <i class="feather icon-edit mr-2"></i> {{ __('Edit Order / Invoice') }}
                                                            </a>
                                                        @endif
                                                        <a class="dropdown-item" href="javascript:void(0);" data-toggle="modal" data-target="#printModal-{{ $data->id }}">
                                                            <i class="feather icon-tag mr-2" style="color: #8b5cf6;"></i> Print Label
                                                        </a>
                                                        <a class="dropdown-item" href="{{ route('invoice.print', $data->id) }}" target="_blank">
                                                            <i class="feather icon-printer mr-2"></i> Print Invoice
                                                        </a>
                                                        @if (check_permission('invoice.pay') && $data->total_due > 0)
                                                            <a class="dropdown-item text-success" href="{{ url('invoice/pay/' . $data->id) }}">
                                                                <i class="feather icon-dollar-sign mr-2"></i> Pay Due
                                                            </a>
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="14" class="text-center text-danger no_data_style">No Invoice Found
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                            <tfoot>
                                <tr class="text-right header_bg">
                                    <td colspan="6" class="header_style_left text-white "><strong>Total: </strong></td>
                                    <td> <strong class="text-white ">{{ number_format($total_amt, 2) }} </strong></td>
                                    <td> <strong class="text-white ">{{ number_format($total_paid, 2) }} </strong></td>
                                    <td> <strong class="text-white ">{{ number_format($total_due, 2) }} </strong></td>
                                    <td colspan="5" class="header_style_right"></td>
                                </tr>
                            </tfoot>
                        </table>

                        {{-- Render modals here outside the table --}}
                        @foreach ($invoices as $data)
                            <div class="modal fade" id="printModal-{{ $data->id }}" tabindex="-1"
                                aria-labelledby="printModalLabel-{{ $data->id }}" aria-hidden="true">
                                <div class="modal-dialog modal-dialog-centered" style="max-width: 400px;">
                                    <div class="modal-content">
                                        <div class="modal-header">
                                            <h5 class="modal-title font-weight-bold" id="printModalLabel-{{ $data->id }}">
                                                <i class="feather icon-tag mr-1 text-purple"></i> {{ __('Print Shipping Label') }}
                                            </h5>
                                            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                                <span aria-hidden="true">&times;</span>
                                            </button>
                                        </div>
                                        <div class="modal-body text-center p-3" style="background: #f1f5f9; overflow-x: auto;">
                                            @include('backend.pages.invoice.shipping-label', ['data' => $data, 'prefix' => 'printableArea'])
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-primary font-weight-bold"
                                                onclick="printDiv('printableArea-{{ $data->id }}')">
                                                <i class="feather icon-printer mr-1"></i> {{ __('Print') }}
                                            </button>
                                            <button type="button" class="btn btn-secondary font-weight-bold"
                                                data-dismiss="modal">{{ __('Close') }}</button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- return amount modal  --}}
                            <form action="{{ route('invoice.return.amount', $data->id) }}" method="POST">
                                @csrf
                                <x-edit-modal title="Payment Amount" sizeClass="modal-md"
                                    id="{{ $data->id }}">
                                    <div class="mt-2 col-md-12">
                                        <label class="form-label font-weight-bold">Date</label>
                                        <input type="date" class="form-control" value="{{ date('Y-m-d') }}"
                                            name="date">
                                        <div class="error">
                                            {{ $errors->has('date') ? $errors->first('date') : '' }}</div>
                                    </div>
                                    <div class="mt-2 col-md-12">
                                        <label class="form-label font-weight-bold">Bank Account *</label>
                                        @php
                                            $bank_accounts = App\Models\BankAccount::where('status', 1)
                                                ->orderBy('bank_name', 'asc')
                                                ->get();
                                        @endphp
                                        <select class="select2" name="bank_id">
                                            @foreach ($bank_accounts as $bank_account)
                                                <option value="{{ $bank_account->id }}">
                                                    {{ $bank_account->bank_name }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>

                                    <div class="mt-2 col-md-12">
                                        <input type="text" name="return_cus_amount" id=""
                                            value="{{ $data->total_paid }}">
                                        <label for="return_paid_amount" class="form-label fw-bold">Amount
                                            *</label>
                                        <input type="number" class="form-control" min="1" step="any"
                                            required placeholder="Enter Amount" name="return_paid_amount"
                                            value="{{ abs($data->total_paid) }}">
                                        <div class="error">
                                            {{ $errors->has('return_paid_amount') ? $errors->first('return_paid_amount') : '' }}
                                        </div>
                                    </div>
                                </x-edit-modal>
                            </form>

                            {{-- delete modal --}}
                            <form action="{{ route('invoice.destroy', $data->id) }}" method="POST">
                                @csrf
                                @method('DELETE')
                                <x-delete-modal title="Invoice" id="{{ $data->id }}" />
                            </form>

                            {{-- Details Modal --}}
                            <div class="modal fade" id="detailsModal-{{ $data->id }}" tabindex="-1" role="dialog" aria-labelledby="detailsModalLabel-{{ $data->id }}" aria-hidden="true">
                                <div class="modal-dialog modal-xl" role="document">
                                    <div class="modal-content" style="border-radius: 12px; overflow: hidden;">
                                        <div class="modal-header bg-primary text-white d-flex align-items-center justify-content-between">
                                            <h5 class="modal-title text-white" id="detailsModalLabel-{{ $data->id }}">
                                                <i class="feather icon-eye mr-2"></i>{{ __('Invoice Details') }} - {{ $data->invoice_no }}
                                            </h5>
                                            <button type="button" class="close text-white close_modal_btn" data-dismiss="modal" aria-label="Close" style="border: none; background: transparent; font-size: 24px; line-height: 1;">
                                                <span aria-hidden="true">&times;</span>
                                            </button>
                                        </div>
                                        <div class="modal-body text-left">
                                            <div class="row">
                                                <!-- Overview -->
                                                <div class="col-md-6 mb-3">
                                                    <h6 class="font-weight-bold text-primary border-bottom pb-2 mb-2"><i class="feather icon-info mr-1"></i> {{ __('Overview') }}</h6>
                                                    <div class="row">
                                                        <div class="col-6 mb-2">
                                                            <div class="text-muted small modal-detail-label">{{ __('Invoice No') }}</div>
                                                            <div class="font-weight-bold text-primary modal-detail-value">{{ $data->invoice_no }}</div>
                                                        </div>
                                                        <div class="col-6 mb-2">
                                                            <div class="text-muted small modal-detail-label">{{ __('Date') }}</div>
                                                            <div class="font-weight-bold modal-detail-value">{{ $data->date }}</div>
                                                        </div>
                                                        <div class="col-6 mb-2">
                                                            <div class="text-muted small modal-detail-label">{{ __('Customer') }}</div>
                                                            <div class="font-weight-bold modal-detail-value d-flex align-items-center flex-wrap" style="gap: 4px;">
                                                                @if($data->isWebsiteOrder())
                                                                    <span class="badge" style="background: linear-gradient(135deg, #2563eb, #1d4ed8); color: #fff; font-size: 10px; font-weight: 700; padding: 2px 6px; border-radius: 4px;" title="{{ __('Website Customer') }}">
                                                                        <i class="feather icon-globe mr-1" style="font-size: 9px;"></i>Web
                                                                    </span>
                                                                @endif
                                                                <span>{{ $data->customer->name }} ({{ $data->customer->phone }})</span>
                                                            </div>
                                                            <button type="button" class="btn btn-xs mt-1" style="font-size:10px; border-radius:12px; padding:1px 8px; border:1px solid #06b6d4; color:#0891b2; background:#f0fdfa; cursor: pointer;" onclick="openCustomerFraudModal('{{ $data->customer->phone }}', '{{ addslashes($data->customer->name) }}')">
                                                                <i class="feather icon-shield mr-1"></i> Check Courier Rating
                                                            </button>
                                                        </div>
                                                        <div class="col-6 mb-2">
                                                            <div class="text-muted small modal-detail-label">{{ __('Branch') }}</div>
                                                            <div class="font-weight-bold modal-detail-value">{{ $data->branch?->name ?? 'N/A' }}</div>
                                                        </div>
                                                        @if (env('APP_ONLINE') == 'yes')
                                                        <div class="col-6 mb-2">
                                                            <div class="text-muted small modal-detail-label">{{ __('Sale Type') }}</div>
                                                            <div class="font-weight-bold modal-detail-value">{{ ucfirst($data->sale_type) }}</div>
                                                        </div>
                                                        @if ($data->sale_type == 'Online')
                                                            <div class="col-6 mb-2">
                                                                <div class="text-muted small modal-detail-label">{{ __('Platform') }}</div>
                                                                <div class="font-weight-bold modal-detail-value">{{ $data->platform?->name ?? 'N/A' }}</div>
                                                            </div>
                                                            <div class="col-6 mb-2">
                                                                <div class="text-muted small modal-detail-label">{{ __('Source Link') }}</div>
                                                                <div class="font-weight-bold modal-detail-value">
                                                                    @if ($data->source_link)
                                                                        <a href="{{ $data->source_link }}" target="_blank">{{ $data->source_link }}</a>
                                                                    @else
                                                                        N/A
                                                                    @endif
                                                                </div>
                                                            </div>
                                                             <div class="col-6 mb-2">
                                                                 <div class="text-muted small modal-detail-label">{{ __('Courier Provider') }}</div>
                                                                 <div class="font-weight-bold modal-detail-value">{{ $data->courier_type ?? 'N/A' }}</div>
                                                             </div>
                                                             <div class="col-6 mb-2">
                                                                 <div class="text-muted small modal-detail-label">{{ __('Consignment ID') }}</div>
                                                                 <div class="font-weight-bold text-primary modal-detail-value">
                                                                     @if(!empty($data->consignment_id))
                                                                         <span class="badge bg-primary text-white p-1" style="font-size: 13px; font-family: monospace;">{{ $data->consignment_id }}</span>
                                                                     @else
                                                                         <span class="badge bg-secondary">N/A</span>
                                                                     @endif
                                                                 </div>
                                                             </div>
                                                        @endif
                                                        @endif
                                                        <div class="col-6 mb-2">
                                                            <div class="text-muted small modal-detail-label">{{ __('Status') }}</div>
                                                            <div>
                                                                @if ($data->status == 0)
                                                                    <span class="badge badge-warning">{{ __('Due') }}</span>
                                                                @elseif($data->status == 1)
                                                                    <span class="badge badge-success">{{ __('Paid') }}</span>
                                                                @elseif($data->status == 2)
                                                                    <span class="badge badge-danger">{{ __('Returned') }}</span>
                                                                @endif
                                                                @if ($data->is_edited == 1 || $data->edit_status == 'edited')
                                                                    <span class="badge badge-info">{{ __('Edited') }}</span>
                                                                @elseif($data->is_edited == 2 || $data->edit_status == 'exchange')
                                                                    <span class="badge badge-primary">{{ __('Exchange') }}</span>
                                                                @endif
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>

                                                <!-- Financial Summary -->
                                                <div class="col-md-6 mb-3">
                                                    <h6 class="font-weight-bold text-primary border-bottom pb-2 mb-2"><i class="feather icon-credit-card mr-1"></i> {{ __('Financials') }}</h6>
                                                    <div class="summary-box-modal">
                                                        <div class="d-flex justify-content-between mb-2">
                                                            <span class="text-muted small modal-detail-label">{{ __('Sub Total') }}</span>
                                                            <span class="font-weight-bold modal-detail-value">{{ number_format($data->estimated_amount, 2) }}</span>
                                                        </div>
                                                        <div class="d-flex justify-content-between mb-2">
                                                            <span class="text-muted small modal-detail-label">{{ __('Discount') }} {{ str_contains($data->discount, '%') ? "({$data->discount})" : '' }}</span>
                                                            <span class="font-weight-bold text-danger">-{{ number_format($data->discount_amount, 2) }}</span>
                                                        </div>
                                                        @if ($data->vat_amount > 0)
                                                            <div class="d-flex justify-content-between mb-2">
                                                                <span class="text-muted small modal-detail-label">{{ __('VAT') }} {{ str_contains($data->vat, '%') ? "({$data->vat})" : '' }}</span>
                                                                <span class="font-weight-bold modal-detail-value">+{{ number_format($data->vat_amount, 2) }}</span>
                                                            </div>
                                                        @endif
                                                        <hr class="my-2">
                                                        <div class="d-flex justify-content-between mb-2">
                                                            <span class="font-weight-bold text-primary modal-detail-label">{{ __('Grand Total') }}</span>
                                                            <span class="font-weight-bold text-primary modal-detail-value" style="font-size: 15px;">{{ number_format($data->total_amount, 2) }}</span>
                                                        </div>
                                                        <div class="d-flex justify-content-between mb-2">
                                                            <span class="text-muted small modal-detail-label">{{ __('Total Paid') }}</span>
                                                            <span class="font-weight-bold text-success">{{ number_format($data->total_paid, 2) }}</span>
                                                        </div>
                                                        <div class="d-flex justify-content-between">
                                                            <span class="text-muted small modal-detail-label">{{ __('Total Due') }}</span>
                                                            <span class="font-weight-bold text-danger">{{ number_format($data->total_due, 2) }}</span>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>

                                              @php
                                                  $raw_modal_items = App\Models\InvoiceItem::where('invoice_id', $data->id)->with('product.unit.related_unit', 'product_variation.size', 'product_variation.color')->get();
                                                  $modal_items = $raw_modal_items->groupBy(function($item) {
                                                      return $item->product_id . '_' . ($item->product_variation_id ?? 0);
                                                  });
                                                  $modal_total_profit = 0;

                                                  $bankTxs = $data->bankTransactions ?? \App\Models\BankTransaction::where('invoice_id', $data->id)->get();
                                                  if (!$bankTxs || !is_iterable($bankTxs)) {
                                                      $bankTxs = collect();
                                                  }
                                                  $isEditedInvoice = ($data->is_edited == 1 || $data->is_edited == 2 || $data->edit_status == 'edited' || $data->edit_status == 'exchange' || count($bankTxs) > 1);
                                                  $firstTx = $bankTxs->where('pay_type', 'invpay')->first();
                                                  $origDate = $firstTx?->date ?? date('Y-m-d', strtotime($data->created_at));
                                                  $origPaid = (float)($firstTx?->amount ?? 0);
                                                  $addedPaid = (float)$bankTxs->where('pay_type', 'invpay_edit')->sum('amount');
                                                  $origAmt = max(0, (float)$data->total_amount - $addedPaid);
                                                  $totalQtyCount = $raw_modal_items->sum('actual_main');
                                                  $origQtyCount = max(1, $totalQtyCount - ($addedPaid > 0 ? 1 : 0));
                                              @endphp

                                              @if ($isEditedInvoice)
                                                  <!-- Edit & Date History Card -->
                                                  <div class="mb-3 p-3 rounded-lg border shadow-sm" style="background: linear-gradient(135deg, #f0fdf4 0%, #eff6ff 100%); border-color: #bfdbfe !important;">
                                                      <div class="d-flex align-items-center justify-content-between mb-2">
                                                          <span class="font-weight-bold text-primary" style="font-size: 13px;">
                                                              <i class="feather icon-calendar mr-1"></i> {{ __('Invoice Edit & Date Breakdown') }}
                                                          </span>
                                                          @if ($data->is_edited == 2 || $data->edit_status == 'exchange')
                                                              <span class="badge badge-primary">{{ __('Exchange') }}</span>
                                                          @else
                                                              <span class="badge badge-info">{{ __('Edited') }}</span>
                                                          @endif
                                                      </div>
                                                      <div class="row">
                                                          <div class="col-12 col-sm-6 mb-2 mb-sm-0">
                                                              <div class="p-2.5 bg-white rounded border border-slate-200 h-100 shadow-sm">
                                                                  <div class="d-flex justify-content-between align-items-center">
                                                                      <span class="text-muted small font-weight-bold uppercase" style="letter-spacing: 0.5px;">{{ __('Initial Sale') }}</span>
                                                                      <span class="badge badge-light border text-dark font-weight-bold">{{ $origDate }}</span>
                                                                  </div>
                                                                  <div class="mt-2 text-dark font-weight-bold" style="font-size: 13px;">
                                                                      <span>{{ __('Qty') }}: <span class="text-primary">{{ $origQtyCount }} pcs</span></span>
                                                                      <span class="text-muted mx-1">|</span>
                                                                      <span>{{ __('Amount') }}: <span class="text-primary">৳{{ number_format($origAmt > 0 ? $origAmt : $origPaid, 2) }}</span></span>
                                                                  </div>
                                                                  <div class="small text-muted mt-1">
                                                                      {{ __('Paid on') }} {{ $origDate }}: <strong class="text-success">৳{{ number_format($origPaid, 2) }}</strong>
                                                                  </div>
                                                              </div>
                                                          </div>
                                                          <div class="col-12 col-sm-6">
                                                              <div class="p-2.5 bg-white rounded border border-slate-200 h-100 shadow-sm">
                                                                  <div class="d-flex justify-content-between align-items-center">
                                                                      <span class="text-success small font-weight-bold uppercase" style="letter-spacing: 0.5px;">{{ __('After Edit') }}</span>
                                                                      <span class="badge badge-info font-weight-bold">{{ $data->date }}</span>
                                                                  </div>
                                                                  <div class="mt-2 text-dark font-weight-bold" style="font-size: 13px;">
                                                                      <span>{{ __('Total Qty') }}: <span class="text-success">{{ $totalQtyCount }} pcs</span></span>
                                                                      <span class="text-muted mx-1">|</span>
                                                                      <span>{{ __('Total Amount') }}: <span class="text-success">৳{{ number_format($data->total_amount, 2) }}</span></span>
                                                                  </div>
                                                                  <div class="small text-muted mt-1">
                                                                      {{ __('Added on') }} {{ $data->date }}: <strong class="text-success">৳{{ number_format($addedPaid, 2) }}</strong>
                                                                  </div>
                                                              </div>
                                                          </div>
                                                      </div>
                                                  </div>
                                              @endif

                                              <!-- Product items table -->
                                              <h6 class="font-weight-bold text-primary border-bottom pb-2 mb-2"><i class="feather icon-box mr-1"></i> {{ __('Items Ordered') }}</h6>
                                              <div class="table-responsive mb-3">
                                                  <table class="table table-bordered table-striped table-sm">
                                                      <thead class="bg-light">
                                                          <tr>
                                                              <th>#</th>
                                                              <th>{{ __('Item Name') }}</th>
                                                              <th>{{ __('Qty') }}</th>
                                                              <th>{{ __('Sale Rate') }}</th>
                                                              <th>{{ __('Purchase Rate') }}</th>
                                                              <th>{{ __('Discount') }}</th>
                                                              <th>{{ __('Sale Subtotal') }}</th>
                                                              <th>{{ __('Purchase Subtotal') }}</th>
                                                              <th>{{ __('Profit') }}</th>
                                                          </tr>
                                                      </thead>
                                                      <tbody>
                                                          @foreach ($modal_items as $m_idx => $m_group)
                                                              @php
                                                                  $m_item = $m_group->first();
                                                                  $tot_main = $m_group->sum('actual_main');
                                                                  $tot_sub = $m_group->sum('actual_sub');
                                                                  $tot_subtotal = $m_group->sum('subtotal');
                                                                  $tot_pur_subtotal = $m_group->sum('pur_subtotal');
                                                                  $tot_inv_subtotal = $m_group->sum('inv_subtotal');
                                                                  $m_profit = $tot_inv_subtotal - $tot_pur_subtotal;
                                                                  $modal_total_profit += $m_profit;

                                                                  $rel_val = $m_item->product?->unit?->related_value ?? 1;
                                                                  $tot_qty_calc = $tot_main + ($tot_sub / ($rel_val ?: 1));
                                                                  $unit_pur_rate = $tot_qty_calc > 0 ? ($tot_pur_subtotal / $tot_qty_calc) : 0;
                                                              @endphp
                                                              <tr>
                                                                  <td>{{ $loop->iteration }}</td>
                                                                  <td>
                                                                      <strong>{{ $m_item->product?->name }}</strong>
                                                                       @if ($m_item->suppliers->isNotEmpty())
                                                                           <span class="badge badge-secondary ml-1">{{ $m_item->suppliers->pluck('name')->implode(', ') }}</span>
                                                                       @endif
                                                                      @if ($m_item->is_return == 1)
                                                                          <span class="badge badge-danger ml-1">{{ __('Return') }}</span>
                                                                      @endif
                                                                      @if ($m_item->product_variation_id != null)
                                                                          <br><small class="text-muted">Variation: {{ $m_item->product_variation?->size?->size }}-{{ $m_item->product_variation?->color?->color }}</small>
                                                                      @endif
                                                                      @if (env('APP_SC') == 'yes' && !empty($m_item->product?->barcode))
                                                                          <br><small class="text-muted">Barcode: {{ $m_item->product?->barcode }}</small>
                                                                      @endif
                                                                      @if (!empty($m_item->imei))
                                                                          <br><small class="text-muted">IMEI: {{ str_replace(',', ', ', $m_item->imei) }}</small>
                                                                      @endif
                                                                      @if($m_item->warranty_value)
                                                                          <br><small class="text-muted">Warranty: {{ $m_item->warranty_value }} {{ $m_item->warranty_unit }}</small>
                                                                      @endif
                                                                  </td>
                                                                  <td>
                                                                      @if ($m_item->product?->unit?->related_unit == null)
                                                                          {{ $tot_main }} {{ $m_item->product?->unit?->name ?? 'pcs' }}
                                                                      @else
                                                                          @if($tot_main == 0 && $tot_sub == 0)
                                                                              0 {{ $m_item->product?->unit?->name }}
                                                                          @else
                                                                              @if($tot_main > 0) {{ $tot_main }} {{ $m_item->product?->unit?->name }} @endif
                                                                              @if($tot_main > 0 && $tot_sub > 0) - @endif
                                                                              @if($tot_sub > 0) {{ $tot_sub }} {{ $m_item->product?->unit?->related_unit?->name }} @endif
                                                                          @endif
                                                                      @endif
                                                                  </td>
                                                                  <td>{{ number_format($m_item->rate, 2) }}</td>
                                                                  <td>{{ number_format($unit_pur_rate, 2) }}</td>
                                                                  <td>{{ $m_item->product_discount }}</td>
                                                                  <td>{{ number_format($tot_subtotal, 2) }}</td>
                                                                  <td>{{ number_format($tot_pur_subtotal, 2) }}</td>
                                                                  <td class="text-success font-weight-bold">{{ number_format($m_profit, 2) }}</td>
                                                              </tr>
                                                          @endforeach
                                                      </tbody>
                                                  </table>
                                              </div>

                                            <div class="row">
                                                <!-- Profit summary -->
                                                <div class="col-md-6 mb-2">
                                                    <div class="p-2 rounded bg-light-success d-flex justify-content-between align-items-center" style="border: 1.5px solid #a7f3d0;">
                                                        <span class="font-weight-bold text-success"><i class="feather icon-trending-up mr-1"></i> {{ __('Total Profit') }}</span>
                                                        <span class="font-weight-bold text-success" style="font-size: 15px;">{{ number_format($modal_total_profit - $data->discount_amount, 2) }}</span>
                                                    </div>
                                                </div>

                                                <!-- Auditing/Create info -->
                                                <div class="col-md-6 text-right">
                                                    <div class="text-muted small">{{ __('Created By') }}: {{ $data->user->name }}</div>
                                                    @if($data->updatedBy)
                                                        <div class="text-muted small">{{ __('Updated By') }}: {{ $data->updatedBy->name }}</div>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-secondary" data-dismiss="modal">{{ __('Close') }}</button>
                                            <a href="{{ route('invoice.print', $data->id) }}" class="btn btn-success">
                                                <i class="feather icon-printer"></i> {{ __('Print') }}
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                        {{ $invoices->onEachSide(1)->links() }}
                    </div>
                </div>
            </div>
        </div>
    </div>



    <div id="bulkPrintContainer" class="d-none">
        @foreach ($invoices as $data)
            @include('backend.pages.invoice.shipping-label', ['data' => $data, 'prefix' => 'printableArea2'])
        @endforeach
    </div>



<!-- Invoice Note Edit Modal -->
<div class="modal fade" id="invoiceNoteModal" tabindex="-1" role="dialog" aria-labelledby="invoiceNoteModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content shadow-lg border-0" style="border-radius: 12px; overflow: hidden;">
            <div class="modal-header py-3" style="background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);">
                <h5 class="modal-title font-weight-bold text-white" id="invoiceNoteModalLabel">
                    <i class="feather icon-file-text mr-1"></i> {{ __("Invoice Note") }} <span id="noteModalInvoiceNo"></span>
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close" style="opacity: 0.9;">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body p-4">
                <input type="hidden" id="noteModalInvoiceId" value="">
                <div class="form-group mb-2">
                    <label class="font-weight-bold text-dark mb-1">{{ __("Order / Invoice Note (Printed on Invoice)") }}</label>
                    <textarea id="noteModalTextarea" class="form-control" rows="4" placeholder="{{ __("Write order note, courier instructions, or special requests here...") }}" style="border-radius: 8px; font-size: 13px;"></textarea>
                    <small class="text-muted d-block mt-1">
                        <i class="feather icon-info mr-1"></i> {{ __("This note is displayed on printed invoices and shipping labels.") }}
                    </small>
                </div>
            </div>
            <div class="modal-footer bg-light py-2 px-4 justify-content-between">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">{{ __("Close") }}</button>
                <button type="button" class="btn btn-warning text-white btn-sm font-weight-bold" id="btnSaveInvoiceNote">
                    <i class="feather icon-check mr-1"></i> {{ __("Save Note") }}
                </button>
            </div>
        </div>
    </div>
</div>

@endsection
@push('js')
    <script>
        // State for Selecting All across All Pages under current status
        var isSelectAllPagesActive = false;
        var totalMatchingInStatus = {{ $totalMatchingCount ?? $invoices->total() }};
        var currentPageCount = {{ $invoices->count() }};

        function selectAllAcrossPages(activate) {
            isSelectAllPagesActive = !!activate;
            let selectAllEl = document.getElementById("selectAll");
            let banner = document.getElementById("selectAllAcrossPagesBanner");
            let curPageMsg = document.getElementById("selectAllBannerCurrentPageMsg");
            let btnSelectAllPages = document.getElementById("btnSelectAllAcrossPages");
            let allPagesMsg = document.getElementById("selectAllBannerAllPagesMsg");
            let btnClear = document.getElementById("btnClearAllPagesSelection");
            let directBtn = document.getElementById("btnDirectSelectAllStatus");
            let directBtnText = document.getElementById("directSelectAllBtnText");

            if (isSelectAllPagesActive) {
                if (selectAllEl) selectAllEl.checked = true;
                document.querySelectorAll(".invoiceCheckbox").forEach(cb => cb.checked = true);
                if (banner) banner.style.display = "block";
                if (curPageMsg) curPageMsg.style.display = "none";
                if (btnSelectAllPages) btnSelectAllPages.style.display = "none";
                if (allPagesMsg) allPagesMsg.style.display = "inline";
                if (btnClear) btnClear.style.display = "inline";
                if (directBtn) {
                    directBtn.classList.add('active');
                    if (directBtnText) directBtnText.innerHTML = '<i class="feather icon-check mr-1"></i> All Selected (' + totalMatchingInStatus + ')';
                }
            } else {
                if (curPageMsg) curPageMsg.style.display = "inline";
                if (btnSelectAllPages) btnSelectAllPages.style.display = "inline";
                if (allPagesMsg) allPagesMsg.style.display = "none";
                if (directBtn) {
                    directBtn.classList.remove('active');
                    if (directBtnText) directBtnText.textContent = 'Select All (' + totalMatchingInStatus + ')';
                }
            }
        }

        function clearAllPagesSelection() {
            isSelectAllPagesActive = false;
            let selectAllEl = document.getElementById("selectAll");
            if (selectAllEl) selectAllEl.checked = false;
            document.querySelectorAll(".invoiceCheckbox").forEach(cb => cb.checked = false);

            let banner = document.getElementById("selectAllAcrossPagesBanner");
            if (banner) banner.style.display = "none";

            let directBtn = document.getElementById("btnDirectSelectAllStatus");
            let directBtnText = document.getElementById("directSelectAllBtnText");
            if (directBtn) {
                directBtn.classList.remove('active');
                if (directBtnText) directBtnText.textContent = 'Select All (' + totalMatchingInStatus + ')';
            }
        }

        function toggleSelectAllStatusDirectly() {
            if (isSelectAllPagesActive) {
                clearAllPagesSelection();
            } else {
                selectAllAcrossPages(true);
            }
        }

        // Header Checkbox click listener
        let selectAllEl = document.getElementById("selectAll");
        if (selectAllEl) {
            selectAllEl.addEventListener("click", function() {
                let checkboxes = document.querySelectorAll(".invoiceCheckbox");
                checkboxes.forEach(checkbox => checkbox.checked = this.checked);

                let banner = document.getElementById("selectAllAcrossPagesBanner");
                if (this.checked) {
                    if (banner) banner.style.display = "block";
                    selectAllAcrossPages(false); // Show banner with option to select all across pages
                } else {
                    clearAllPagesSelection();
                }
            });
        }

        // Row Checkboxes change listener
        document.querySelectorAll(".invoiceCheckbox").forEach(cb => {
            cb.addEventListener("change", function() {
                if (!this.checked && isSelectAllPagesActive) {
                    isSelectAllPagesActive = false;
                    let directBtn = document.getElementById("btnDirectSelectAllStatus");
                    let directBtnText = document.getElementById("directSelectAllBtnText");
                    if (directBtn) {
                        directBtn.classList.remove('active');
                        if (directBtnText) directBtnText.textContent = 'Select All (' + totalMatchingInStatus + ')';
                    }
                    let allPagesMsg = document.getElementById("selectAllBannerAllPagesMsg");
                    let curPageMsg = document.getElementById("selectAllBannerCurrentPageMsg");
                    let btnSelectAllPages = document.getElementById("btnSelectAllAcrossPages");
                    if (allPagesMsg) allPagesMsg.style.display = "none";
                    if (curPageMsg) curPageMsg.style.display = "inline";
                    if (btnSelectAllPages) btnSelectAllPages.style.display = "inline";
                }
                let checkedCount = document.querySelectorAll(".invoiceCheckbox:checked").length;
                let totalRowCheckboxes = document.querySelectorAll(".invoiceCheckbox").length;
                if (selectAllEl) {
                    selectAllEl.checked = (checkedCount === totalRowCheckboxes && totalRowCheckboxes > 0);
                }
                let banner = document.getElementById("selectAllAcrossPagesBanner");
                if (checkedCount === 0 && !isSelectAllPagesActive) {
                    if (banner) banner.style.display = "none";
                }
            });
        });

        function openClearDuesModal() {
            let selectedInvoices = document.querySelectorAll(".invoiceCheckbox:checked");

            if (!isSelectAllPagesActive && selectedInvoices.length === 0) {
                if (typeof toastMagic !== 'undefined' && toastMagic.error) {
                    toastMagic.error("{{ __('Please select at least one invoice to clear due.') }}");
                } else {
                    alert("{{ __('Please select at least one invoice using checkboxes to clear due.') }}");
                }
                return;
            }

            let ids = [];
            let totalDue = 0;

            if (isSelectAllPagesActive) {
                document.getElementById("modalSelectAllPagesInput").value = "1";
                document.getElementById("selectedInvoiceIdsInput").value = "[]";
                document.getElementById("modalSelectedCount").textContent = "{{ $totalDueMatchingCount ?? $totalMatchingCount }} (All in {{ ucwords(str_replace('_', ' ', $curStatus ?? 'All')) }})";
                document.getElementById("modalTotalDue").textContent = "TK {{ number_format($totalDueAllMatching ?? 0, 2) }}";
            } else {
                document.getElementById("modalSelectAllPagesInput").value = "0";
                selectedInvoices.forEach(cb => {
                    ids.push(cb.value);
                    let row = cb.closest('tr');
                    if (row) {
                        let dueCell = row.querySelector('.invoice-due-val');
                        if (dueCell) {
                            totalDue += parseFloat(dueCell.textContent.replace(/[^0-9.-]+/g, '')) || 0;
                        }
                    }
                });
                document.getElementById("selectedInvoiceIdsInput").value = JSON.stringify(ids);
                document.getElementById("modalSelectedCount").textContent = ids.length;
                document.getElementById("modalTotalDue").textContent = "TK " + totalDue.toFixed(2);
            }

            $('#clearDuesModal').modal('show');
        }

        function printSelectedInvoices() {
            let selectedInvoices = document.querySelectorAll(".invoiceCheckbox:checked");

            if (!isSelectAllPagesActive && selectedInvoices.length === 0) {
                if (typeof toastMagic !== 'undefined' && toastMagic.error) {
                    toastMagic.error("{{ __('Please select at least one invoice to print.') }}");
                } else {
                    alert("{{ __('Please select at least one invoice to print.') }}");
                }
                return;
            }

            if (isSelectAllPagesActive) {
                var printUrl = `{{ route('invoice.bulk-print') }}?select_all_pages=1&filter_status={{ urlencode($curStatus) }}&startDate={{ urlencode($startDate ?? '') }}&endDate={{ urlencode($endDate ?? '') }}&customer_id={{ urlencode($customer_id ?? '') }}&product_id={{ urlencode($product_id ?? '') }}&category_id={{ urlencode($category_id ?? '') }}&supplier_id={{ urlencode($supplier_id ?? '') }}&order_source={{ urlencode($order_source ?? 'all') }}&platform_id={{ urlencode($platform_id ?? '') }}&invoice_no={{ urlencode($invoice_no ?? '') }}&barcode={{ urlencode($barcode ?? ($invoice_no ?? '')) }}`;
                window.open(printUrl, '_blank');
                return;
            }

            $('.modal').modal('hide'); // Close modal

            setTimeout(() => {
                let printContents = "";
                selectedInvoices.forEach(invoice => {
                    let invoiceId = invoice.value;
                    let invoiceDiv = document.getElementById("printableArea2-" + invoiceId);
                    if (invoiceDiv) {
                        printContents += '<div class="print-label-item">' + invoiceDiv.outerHTML + '</div>';
                    }
                });

                if (printContents) {
                    let originalContents = document.body.innerHTML;
                    document.body.innerHTML = `
                    <!DOCTYPE html>
                    <html>
                    <head>
                    <title>{{ __('Shipping Labels Print') }}</title>
                    <style>
                        @page {
                            size: 75mm 100mm;
                            margin: 0;
                        }
                        * {
                            box-sizing: border-box;
                        }
                        body {
                            margin: 0 !important;
                            padding: 0 !important;
                            background: #ffffff !important;
                            font-family: 'Segoe UI', Roboto, Helvetica, Arial, sans-serif !important;
                            -webkit-print-color-adjust: exact !important;
                            print-color-adjust: exact !important;
                        }
                        .print-label-item {
                            width: 75mm !important;
                            margin: 0 auto !important;
                            padding: 0 !important;
                            page-break-after: always !important;
                            break-after: page !important;
                        }
                        .print-label-item:last-child {
                            page-break-after: auto !important;
                            break-after: auto !important;
                        }
                        .shipping-label-card {
                            border: none !important;
                            border-radius: 0 !important;
                            box-shadow: none !important;
                            width: 75mm !important;
                            max-width: 75mm !important;
                            min-height: 100mm !important;
                            margin: 0 auto !important;
                            page-break-inside: avoid !important;
                        }
                        .modal, .modal-backdrop {
                            display: none !important;
                        }
                    </style>
                    </head>
                    <body>` + printContents + `</body></html>`;

                    window.print();
                    document.body.innerHTML = originalContents;
                    window.location.reload();
                }
            }, 300);
        }

        function printDiv(divId) {
            var el = document.getElementById(divId);
            if (!el) return;
            var content = el.outerHTML;
            var originalContent = document.body.innerHTML;
            document.body.innerHTML = `
            <!DOCTYPE html>
            <html>
            <head>
            <title>{{ __('Shipping Label Print') }}</title>
            <style>
                @page {
                    size: 75mm 100mm;
                    margin: 0;
                }
                * {
                    box-sizing: border-box;
                }
                body {
                    margin: 0 !important;
                    padding: 0 !important;
                    background: #ffffff !important;
                    font-family: 'Segoe UI', Roboto, Helvetica, Arial, sans-serif !important;
                    -webkit-print-color-adjust: exact !important;
                    print-color-adjust: exact !important;
                }
                .shipping-label-card {
                    border: none !important;
                    border-radius: 0 !important;
                    box-shadow: none !important;
                    width: 75mm !important;
                    max-width: 75mm !important;
                    min-height: 100mm !important;
                    margin: 0 auto !important;
                    page-break-inside: avoid !important;
                }
            </style>
            </head>
            <body>` + content + `</body></html>`;

            window.print();
            document.body.innerHTML = originalContent;
            window.location.reload();
        }

        function downloadOnlineSaleExcel() {
            let selectedInvoices = document.querySelectorAll(".invoiceCheckbox:checked");
            let currentUrl = new URL(window.location.href);
            let params = new URLSearchParams(currentUrl.search);

            params.set('export', 'excel');
            params.delete('page'); // Export all records rather than just current page pagination

            if (typeof isSelectAllPagesActive !== 'undefined' && isSelectAllPagesActive) {
                params.set('select_all_pages', '1');
                params.delete('invoice_ids');
            } else if (selectedInvoices.length > 0) {
                let ids = [];
                selectedInvoices.forEach(cb => ids.push(cb.value));
                params.set('invoice_ids', ids.join(','));
                params.delete('select_all_pages');
            } else {
                params.delete('invoice_ids');
                params.delete('select_all_pages');
            }

            // Keep active tab status if not present in query string
            let curStatusVal = "{{ $curStatus ?? ($activeStatus ?? 'all') }}";
            if (curStatusVal && !params.has('status')) {
                params.set('status', curStatusVal);
            }

            window.location.href = "{{ route('invoice.online.sale') }}?" + params.toString();
        }

        // Online Carousel Scroll
        document.addEventListener('DOMContentLoaded', function() {
            var btnLeft = document.getElementById('scrollOnlinePillsLeft');
            var btnRight = document.getElementById('scrollOnlinePillsRight');
            var track = document.getElementById('onlinePillsTrack');
            if (btnLeft && track) {
                btnLeft.addEventListener('click', function() {
                    track.scrollBy({ left: -250, behavior: 'smooth' });
                });
            }
            if (btnRight && track) {
                btnRight.addEventListener('click', function() {
                    track.scrollBy({ left: 250, behavior: 'smooth' });
                });
            }
        });

        // Single order status change (with stock restore warning if returning/cancelling)
        function changeSingleOrderStatus(invoiceId, newStatus) {
            var warnMsg = "Are you sure you want to change this order status to '" + newStatus + "'?";
            if (newStatus === 'returned' || newStatus === 'cancelled') {
                warnMsg += "\n\nNote: Changing status here does NOT automatically add stock back. Use 'Scan to Update' when products physically arrive to add stock.";
            } else if (newStatus === 'in_courier' || newStatus === 'all_in_courier') {
                warnMsg = "Change order status to 'ALL IN COURIER'?\n\nIf this order has not been sent to courier yet, it will be automatically dispatched to Courier API (Steadfast/Pathao) and assigned a Consignment ID.";
            }

            if (!confirm(warnMsg)) {
                return;
            }

            fetch(`{{ url('/invoice/online/update-status') }}/${invoiceId}`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ 
                    order_status: newStatus,
                    status: newStatus 
                })
            })
            .then(async res => {
                const ct = res.headers.get('content-type') || '';
                if (ct.includes('application/json')) {
                    return await res.json();
                } else {
                    return { success: res.ok, message: res.ok ? 'Status updated successfully' : 'Server error (' + res.status + ')' };
                }
            })
            .then(data => {
                if (data.success) {
                    if (typeof toastr !== 'undefined') {
                        toastr.success(data.message);
                    } else {
                        alert(data.message);
                    }
                    setTimeout(() => location.reload(), 600);
                } else {
                    alert(data.message || 'Error updating status');
                }
            })
            .catch(err => alert('Network error: ' + err));
        }

        // Bulk status change (with stock restore warning if returning/cancelling)
        function performBulkStatusChange(newStatus) {
            var selectedIds = [];
            document.querySelectorAll('.invoiceCheckbox:checked').forEach(cb => selectedIds.push(cb.value));

            if (!isSelectAllPagesActive && selectedIds.length === 0) {
                alert('Please select at least one invoice.');
                return;
            }

            var totalCount = isSelectAllPagesActive ? {{ $totalMatchingCount ?? $invoices->total() }} : selectedIds.length;
            var confirmMsg = "Update " + totalCount + (isSelectAllPagesActive ? " orders (ALL in '{{ ucwords(str_replace('_', ' ', $curStatus ?? 'All')) }}')" : " selected order(s)") + " to '" + newStatus.toUpperCase() + "'?";
            if (newStatus === 'returned' || newStatus === 'cancelled') {
                confirmMsg += "\n\n⚠️ IMPORTANT: Products for these orders will be RESTORED to stock inventory!";
            } else if (newStatus === 'in_courier' || newStatus === 'all_in_courier') {
                confirmMsg = "Update " + totalCount + (isSelectAllPagesActive ? " orders (ALL in '{{ ucwords(str_replace('_', ' ', $curStatus ?? 'All')) }}')" : " selected order(s)") + " to 'ALL IN COURIER'?\n\nOrders not yet sent to courier will be automatically dispatched to Courier API (Steadfast/Pathao) and assigned Consignment IDs.";
            }

            if (!confirm(confirmMsg)) {
                return;
            }

            var payload = {
                invoice_ids: isSelectAllPagesActive ? [] : selectedIds,
                select_all_pages: isSelectAllPagesActive ? 1 : 0,
                filter_status: '{{ $curStatus }}',
                startDate: '{{ $startDate }}',
                endDate: '{{ $endDate }}',
                customer_id: '{{ $customer_id }}',
                product_id: '{{ $product_id }}',
                category_id: '{{ $category_id ?? '' }}',
                supplier_id: '{{ $supplier_id ?? '' }}',
                platform_id: '{{ $platform_id }}',
                order_source: '{{ $order_source ?? "all" }}',
                barcode: '{{ $barcode ?? ($invoice_no ?? '') }}',
                invoice_no: '{{ $invoice_no ?? '' }}',
                order_status: newStatus,
                status: newStatus
            };

            fetch(`{{ route('invoice.online.bulk-status') }}`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                },
                body: JSON.stringify(payload)
            })
            .then(async res => {
                const ct = res.headers.get('content-type') || '';
                if (ct.includes('application/json')) {
                    return await res.json();
                } else {
                    return { success: res.ok, message: res.ok ? 'Status updated successfully' : 'Server error (' + res.status + ')' };
                }
            })
            .then(data => {
                if (data.success) {
                    alert(data.message);
                    location.reload();
                } else {
                    alert(data.message || 'Bulk status change failed');
                }
            })
            .catch(err => alert('Network error: ' + err));
        }

        
        // Order Note View/Edit via Modal and AJAX
        function viewOrderNote(invoiceId, currentNote, invoiceNo) {
            $("#noteModalInvoiceId").val(invoiceId);
            $("#noteModalInvoiceNo").text(invoiceNo ? " - #" + invoiceNo : "");
            $("#noteModalTextarea").val(currentNote || "");
            $("#invoiceNoteModal").modal("show");
        }

        $(document).on("click", "#btnSaveInvoiceNote", function() {
            var invoiceId = $("#noteModalInvoiceId").val();
            var note = $("#noteModalTextarea").val();
            var btn = $(this);

            btn.prop("disabled", true).html('<i class="fa fa-spinner fa-spin mr-1"></i> {{ __("Saving...") }}');

            $.ajax({
                url: "{{ url('/invoice') }}/" + invoiceId + "/update-note",
                type: "POST",
                data: {
                    _token: "{{ csrf_token() }}",
                    note: note
                },
                success: function(res) {
                    btn.prop("disabled", false).html('<i class="feather icon-check mr-1"></i> {{ __("Save Note") }}');
                    if (res.success) {
                        $("#invoiceNoteModal").modal("hide");
                        // Update attribute on note buttons in row
                        var escaped = (note || "").replace(/'/g, "\'").replace(/"/g, "&quot;");
                        $(`button[onclick*="viewOrderNote(${invoiceId}"]`).attr("onclick", `viewOrderNote(${invoiceId}, '${escaped}')`);
                        if (typeof iziToast !== "undefined") {
                            iziToast.success({
                                title: "{{ __('Success') }}",
                                message: res.message,
                                position: "topRight"
                            });
                        } else {
                            alert(res.message);
                        }
                    }
                },
                error: function() {
                    btn.prop("disabled", false).html('<i class="feather icon-check mr-1"></i> {{ __("Save Note") }}');
                    alert("{{ __('Error saving invoice note.') }}");
                }
            });
        });

// Customer Fraud Check Modal
        function checkCustomerFraud(phone, name) {
            if (typeof openCustomerFraudModal === 'function') {
                openCustomerFraudModal(phone, name);
            } else if (typeof window.openCustomerFraudModal === 'function') {
                window.openCustomerFraudModal(phone, name);
            }
        }

        // Send single invoice to courier
        function showCourierDispatchAlert(title, errors, allowReload) {
            const box = document.getElementById('courierDispatchAlert');
            const titleEl = document.getElementById('courierDispatchAlertTitle');
            const listEl = document.getElementById('courierDispatchAlertList');
            const reloadWrap = document.getElementById('courierDispatchReloadWrap');
            if (!box || !titleEl || !listEl) return;

            titleEl.textContent = title || 'Courier Dispatch Failed';
            listEl.innerHTML = '';
            const items = Array.isArray(errors) && errors.length ? errors : ['Unknown courier API error'];
            items.forEach(msg => {
                const li = document.createElement('li');
                li.textContent = msg;
                listEl.appendChild(li);
            });
            if (reloadWrap) {
                reloadWrap.classList.toggle('d-none', !allowReload);
            }
            box.classList.remove('d-none');
            box.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }

        function hideCourierDispatchAlert() {
            const box = document.getElementById('courierDispatchAlert');
            if (box) box.classList.add('d-none');
        }

        function sendSingleToCourier(invoiceId, triggerBtn) {
            if (!invoiceId) return;
            if (!confirm("Send this invoice to Courier API?")) {
                return;
            }
            hideCourierDispatchAlert();

            var btn = triggerBtn || ((window.event && window.event.target) ? window.event.target.closest('button') : null);
            var originalHtml = btn ? btn.innerHTML : '';
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="feather icon-loader fa-spin mr-1"></i> Sending...';
            }

            fetch(`{{ route('invoice.online.send-courier') }}`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    invoice_id: invoiceId
                })
            })
            .then(async res => {
                const data = await res.json().catch(() => ({}));
                return { ok: res.ok, status: res.status, data: data };
            })
            .then(({ ok, data }) => {
                if (ok && data.success) {
                    if (typeof toastr !== 'undefined') {
                        toastr.success(data.message || 'Invoice sent to Courier successfully!');
                    } else {
                        alert(data.message || 'Invoice sent to Courier successfully!');
                    }
                    setTimeout(() => location.reload(), 1000);
                } else {
                    var errList = (Array.isArray(data.errors) && data.errors.length) ? data.errors : [data.message || 'Failed to send to courier.'];
                    var errMsg = errList.join("\n");
                    showCourierDispatchAlert('Courier Dispatch Failed', errList, false);
                    if (typeof toastr !== 'undefined') {
                        toastr.error(errMsg);
                    } else {
                        alert(errMsg);
                    }
                    if (btn) {
                        btn.disabled = false;
                        btn.innerHTML = originalHtml;
                    }
                }
            })
            .catch(err => {
                showCourierDispatchAlert('Network Error While Sending to Courier', [String(err)], false);
                alert('Network error while sending to courier: ' + err);
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = originalHtml;
                }
            });
        }

        // Send selected invoices to courier
        function sendSelectedToCourier() {
            var selectedIds = [];
            document.querySelectorAll('.invoiceCheckbox:checked').forEach(cb => selectedIds.push(cb.value));
            if (!isSelectAllPagesActive && selectedIds.length === 0) {
                alert('Please select at least one order to send to courier.');
                return;
            }

            var totalCount = isSelectAllPagesActive ? {{ $totalMatchingCount ?? $invoices->total() }} : selectedIds.length;
            if (!confirm("Send " + totalCount + (isSelectAllPagesActive ? " orders (ALL in '{{ ucwords(str_replace('_', ' ', $curStatus ?? 'All')) }}')" : " selected order(s)") + " to Steadfast Courier?")) {
                return;
            }
            hideCourierDispatchAlert();

            var btn = document.querySelector('.btn-action-orange');
            var originalHtml = btn ? btn.innerHTML : '';
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="feather icon-loader fa-spin mr-1"></i> <span>Sending...</span>';
            }

            var payload = {
                invoice_ids: isSelectAllPagesActive ? [] : selectedIds,
                select_all_pages: isSelectAllPagesActive ? 1 : 0,
                filter_status: '{{ $curStatus }}',
                startDate: '{{ $startDate }}',
                endDate: '{{ $endDate }}',
                customer_id: '{{ $customer_id }}',
                product_id: '{{ $product_id }}',
                category_id: '{{ $category_id ?? '' }}',
                supplier_id: '{{ $supplier_id ?? '' }}',
                platform_id: '{{ $platform_id }}',
                order_source: '{{ $order_source ?? "all" }}',
                barcode: '{{ $barcode ?? ($invoice_no ?? '') }}',
                invoice_no: '{{ $invoice_no ?? '' }}'
            };

            fetch(`{{ route('invoice.online.send-courier') }}`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                },
                body: JSON.stringify(payload)
            })
            .then(async res => {
                const data = await res.json().catch(() => ({}));
                return { ok: res.ok, status: res.status, data: data };
            })
            .then(({ ok, data }) => {
                const errList = Array.isArray(data.errors) ? data.errors : [];
                if (ok && data.success && errList.length === 0) {
                    if (typeof toastr !== 'undefined') {
                        toastr.success(data.message || (totalCount + ' orders dispatched to courier successfully!'));
                    } else {
                        alert(data.message || (totalCount + ' orders dispatched to courier successfully!'));
                    }
                    setTimeout(() => location.reload(), 1200);
                } else if (ok && data.success && errList.length > 0) {
                    // Partial success: keep failed order reasons visible instead of auto-reloading over them
                    showCourierDispatchAlert((data.count || 0) + 'টি অর্ডার গেছে, কিন্তু ' + errList.length + 'টি অর্ডার যায়নি:', errList, true);
                    if (typeof toastr !== 'undefined') {
                        toastr.warning((data.count || 0) + ' sent, ' + errList.length + ' failed. নিচের লাল বক্সে কারণ দেখুন।');
                    }
                    if (btn) {
                        btn.disabled = false;
                        btn.innerHTML = originalHtml;
                    }
                } else {
                    var finalErrs = errList.length ? errList : [data.message || 'Courier placement failed.'];
                    showCourierDispatchAlert('Courier Dispatch Failed', finalErrs, false);
                    var errMsg = finalErrs.join("\n");
                    if (typeof toastr !== 'undefined') {
                        toastr.error(errMsg);
                    } else {
                        alert(errMsg);
                    }
                    if (btn) {
                        btn.disabled = false;
                        btn.innerHTML = originalHtml;
                    }
                }
            })
            .catch(err => {
                showCourierDispatchAlert('Network Error While Sending to Courier', [String(err)], false);
                alert('Network error while sending to courier: ' + err);
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = originalHtml;
                }
            });
        }

        // Sync courier status
        function syncCourierStatus() {
            var selectedIds = [];
            document.querySelectorAll('.invoiceCheckbox:checked').forEach(cb => selectedIds.push(cb.value));

            var totalCount = isSelectAllPagesActive ? {{ $totalMatchingCount ?? $invoices->total() }} : selectedIds.length;
            var confirmMsg = totalCount > 0 
                ? "Sync live courier delivery status for " + totalCount + (isSelectAllPagesActive ? " orders (ALL in this status)?" : " selected order(s)?")
                : "Sync live courier delivery status for all orders?";

            if (!confirm(confirmMsg)) {
                return;
            }

            var btn = document.querySelector('.btn-action-cyan');
            var originalHtml = btn ? btn.innerHTML : '';
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="feather icon-loader fa-spin mr-1"></i> <span>Syncing...</span>';
            }

            var payload = {
                invoice_ids: isSelectAllPagesActive ? [] : (selectedIds.length > 0 ? selectedIds : null),
                select_all_pages: isSelectAllPagesActive ? 1 : 0,
                filter_status: '{{ $curStatus }}',
                startDate: '{{ $startDate }}',
                endDate: '{{ $endDate }}',
                customer_id: '{{ $customer_id }}',
                product_id: '{{ $product_id }}',
                category_id: '{{ $category_id ?? '' }}',
                supplier_id: '{{ $supplier_id ?? '' }}',
                platform_id: '{{ $platform_id }}',
                order_source: '{{ $order_source ?? "all" }}',
                barcode: '{{ $barcode ?? ($invoice_no ?? '') }}',
                invoice_no: '{{ $invoice_no ?? '' }}'
            };

            fetch(`{{ route('invoice.online.sync-courier') }}`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                },
                body: JSON.stringify(payload)
            })
            .then(async res => {
                const data = await res.json().catch(() => ({}));
                return { ok: res.ok, status: res.status, data: data };
            })
            .then(({ ok, data }) => {
                if (ok && data.success) {
                    if (typeof toastr !== 'undefined') {
                        toastr.success(data.message || 'Courier status synced successfully!');
                    } else {
                        alert(data.message || 'Courier status synced successfully!');
                    }
                    setTimeout(() => location.reload(), 1200);
                } else {
                    alert(data.message || 'Courier sync failed.');
                    if (btn) {
                        btn.disabled = false;
                        btn.innerHTML = originalHtml;
                    }
                }
            })
            .catch(err => {
                alert('Network error during sync: ' + err);
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = originalHtml;
                }
            });
        }

        // Sync a single invoice live from Steadfast
        function syncSingleInvoice(invoiceId) {
            var icon = document.getElementById('syncIcon-' + invoiceId);
            if (icon) {
                icon.classList.add('fa-spin');
            }

            fetch(`{{ route('invoice.online.sync-courier') }}`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ invoice_id: invoiceId })
            })
            .then(async res => {
                const data = await res.json().catch(() => ({}));
                return { ok: res.ok, data: data };
            })
            .then(({ ok, data }) => {
                if (icon) icon.classList.remove('fa-spin');
                if (ok && data.success) {
                    var newSt = data.new_status || '';
                    if (newSt) {
                        var badge = document.getElementById('courierStatusBadge-' + invoiceId);
                        if (badge) {
                            badge.innerHTML = '<i class="feather icon-check mr-1"></i> ' + newSt;
                            if (newSt.toLowerCase() === 'delivered') {
                                badge.style.background = '#dcfce7';
                                badge.style.color = '#16a34a';
                            } else if (newSt.toLowerCase().includes('partial')) {
                                badge.style.background = '#ccfbf1';
                                badge.style.color = '#0f766e';
                            } else if (newSt.toLowerCase().includes('return')) {
                                badge.style.background = '#fee2e2';
                                badge.style.color = '#dc2626';
                            } else if (newSt.toLowerCase().includes('transit')) {
                                badge.style.background = '#e0f2fe';
                                badge.style.color = '#0284c7';
                            }
                        }
                    }
                    if (typeof toastr !== 'undefined') {
                        toastr.success(data.message || 'Status synced successfully!');
                    } else {
                        alert(data.message || 'Status synced successfully!');
                    }
                    setTimeout(() => location.reload(), 1000);
                } else {
                    alert(data.message || 'Single sync failed.');
                }
            })
            .catch(err => {
                if (icon) icon.classList.remove('fa-spin');
                alert('Sync error: ' + err);
            });
        }

        // Fixed-position Action dropdown so it is never clipped when table has 1 or few rows
        function positionTableActionDropdown($dropdown) {
            var $btn = $dropdown.find('[data-toggle="dropdown"]');
            var $menu = $dropdown.find('.dropdown-menu');
            if (!$btn.length || !$menu.length) return;

            var btnRect = $btn[0].getBoundingClientRect();
            $menu.css({
                top: '0px',
                left: '0px',
                right: 'auto',
                bottom: 'auto',
                maxHeight: 'none',
                overflowY: 'visible',
                display: 'block',
                visibility: 'hidden'
            });

            var menuWidth = $menu.outerWidth() || 240;
            var menuHeight = $menu.outerHeight() || 320;
            var vw = window.innerWidth || document.documentElement.clientWidth;
            var vh = window.innerHeight || document.documentElement.clientHeight;

            var leftPos = btnRect.right - menuWidth;
            if (leftPos < 10) leftPos = 10;
            if (leftPos + menuWidth > vw - 10) leftPos = Math.max(10, vw - menuWidth - 10);

            var spaceBelow = vh - btnRect.bottom - 12;
            var spaceAbove = btnRect.top - 12;
            var topPos;
            var maxH = vh - 24;

            if (spaceBelow >= menuHeight || spaceBelow >= spaceAbove) {
                topPos = btnRect.bottom + 4;
                maxH = Math.max(150, vh - topPos - 12);
            } else {
                maxH = Math.max(150, spaceAbove - 4);
                var actualH = Math.min(menuHeight, maxH);
                topPos = Math.max(12, btnRect.top - actualH - 4);
            }

            $menu.css({
                top: topPos + 'px',
                left: leftPos + 'px',
                maxHeight: maxH + 'px',
                overflowY: 'auto',
                display: '',
                visibility: 'visible'
            });
        }

        $(document).on('show.bs.dropdown shown.bs.dropdown', '#datatable-buttons .dropdown', function () {
            positionTableActionDropdown($(this));
        });

        $('.online-table-responsive').on('scroll', function () {
            $('#datatable-buttons .dropdown.show [data-toggle="dropdown"]').dropdown('hide');
        });

        $(window).on('scroll resize', function () {
            var $openDropdown = $('#datatable-buttons .dropdown.show');
            if ($openDropdown.length) {
                positionTableActionDropdown($openDropdown);
            }
        });
    </script>
@endpush
