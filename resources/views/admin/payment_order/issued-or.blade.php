@extends('layouts.master')

@section('title')
Issued OR
@endsection

@section('active-issuedor')
active
@endsection

@section('content')
<div class="container-fluid px-4">
    <h1 class="mt-4">Issued OR</h1>
    <ol class="breadcrumb mb-4">
        <li class="breadcrumb-item active">Issued OR</li>
    </ol>

    <div class="card mb-4">
        <div class="card-header">
            <i class="fas fa-file-invoice-dollar me-1"></i>
            List of Issued Official Receipts
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover table-bordered table-striped">
                    <thead>
                        <tr>
                            <td colspan="10">
                                <div class="d-flex  mb-0">
                                    <form action="" method="get">
                                        <div class="d-flex">
                                            <input type="text" name="search" class="form-control form-control-sm me-2" placeholder="Search by Order Number or Permittee Name" value="{{ request('search') }}">
                                            <button class="btn btn-primary btn-sm me-2" type="submit"><i class="fas fa-search"></i> Search</button>
                                        </div>
                                    </form>
                                    <div>
                                        <button class="btn btn-sm btn-outline-secondary me-2" data-bs-target="#sortModal" data-bs-toggle="modal">
                                            <i class="fa-solid fa-sort mr-2"></i> Sort
                                        </button>
                                        <div class="modal fade" id="sortModal">
                                            <div class="modal-dialog">
                                                <form class="modal-content" action="" method="get" >
                                                    <div class="modal-header">
                                                        <h5 class="modal-title" id="sortModalLabel">Sort</h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                    </div>
                                                    <div class="modal-body">
                                                        <input type="hidden" name="search" value="{{ request('search') }}" >
                                                        <div class="mb-2">
                                                            <select name="sort_by" id="" placeholder="Sort By" class="form-select">
                                                                <option value="">-Select Sort By-</option>
                                                                <option value="order_number" {{ request('sort_by') == 'order_number' ? 'selected' : ''}}>Bill Number</option>
                                                                <option value="serial_number" {{ request('sort_by') == 'serial_number' ? 'selected' : ''}}>Serial Number</option>
                                                                <option value="ltpApplication.application_no" {{ request('sort_by') == 'ltpApplication.application_no' ? 'selected' : ''}}>Application Number</option>
                                                            </select>
                                                        </div>
                                                        <div class="mb-2">
                                                            <select class="form-select" name="sort_order" id="" placeholder="Sort Order">
                                                                <option value="">-Select Sort Order-</option>
                                                                <option value="asc" {{ request('sort_order') == 'asc' ? 'selected' : ''}}>Ascending</option>
                                                                <option value="desc" {{ request('sort_order') == 'desc' ? 'selected' : ''}}>Descending</option>
                                                            </select>
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button class="btn btn-primary">Sort</button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <th>OR Number</th>
                            <th>Application No.</th>
                            <th>Permittee</th>
                            <th>Payment Date</th>
                            <th>Payment Method</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($payment_orders as $po)
                            <tr>
                                <td>{{ $po->payment_reference }}</td>
                                <td>{{ $po->ltpApplication->application_no }}</td>
                                <td>{{ $po->ltpApplication->permittee->user->personalInfo->first_name . ' ' . $po->ltpApplication->permittee->user->personalInfo->last_name }}</td>
                                <td>{{ $po->payment_date->format('F d, Y') }}</td>
                                <td><span class="badge rounded-pill bg-{{ $po->payment_method === 'cash' ? 'success' : 'info' }}">{{ strtoupper($po->payment_method) }}</span></td>
                                <td>
                                    <a href="{{ route('paymentorder.viewreceipt', Crypt::encryptString($po->id)) }}" target="_blank" class="btn btn-sm btn-info">View</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center">No records found</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
                <br>
                {{ $payment_orders->appends(request()->query())->links() }}
            </div>
        </div>
    </div>
</div>


@endsection



