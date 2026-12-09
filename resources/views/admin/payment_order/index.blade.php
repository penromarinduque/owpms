@extends('layouts.master')

@section('title')
Order of Payments
@endsection

@section('active-paymentorder')
active
@endsection

@section('content')
<div class="container-fluid px-4">
    <h1 class="mt-4">Order of Payments</h1>
    <ol class="breadcrumb mb-4">
        <li class="breadcrumb-item"><a href="{{ route('ltpapplication.index') }}">Applications</a></li>
        <li class="breadcrumb-item active">Order of Payments</li>
    </ol>

    <div class="card mb-4">
        <div class="card-header">
            <i class="fas fa-file-invoice-dollar me-1"></i>
            Order of Payments List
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
                            <th width="250px">Application No.</th>
                            {{-- <th width="250px">Order Number</th> --}}
                            <th class="text-center" width="160px">Date Issued</th>
                            <th>Permittee</th>
                            <th width="170px" class="text-center">Payment Method</th>
                            <th>Payment Reference</th>
                            <th>Receipt</th>
                            <th>Serial Number</th>
                            <th>Bill No.</th>
                            <th class="text-center" width="80px">Status</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($paymentOrders as $paymentOrder)
                            <tr>
                                <td>{{ $paymentOrder->ltpApplication->application_no }}</td>
                                {{-- <td>{{ $paymentOrder->order_number }}</td> --}}
                                <td class="text-center">{{ $paymentOrder->issued_date->format("F d, Y") }}</td>
                                <td>{{ $paymentOrder->ltpApplication->permittee->user->personalInfo->first_name . ' ' . $paymentOrder->ltpApplication->permittee->user->personalInfo->last_name }}</td>
                                <td class="text-center">{{ strtoupper($paymentOrder->payment_method) }}</td>
                                <td>{{ $paymentOrder->payment_reference ? $paymentOrder->payment_reference : 'N/A' }}</td>
                                <td>{{ $paymentOrder->receipt ? $paymentOrder->receipt : 'N/A' }}</td>
                                <td>{{ $paymentOrder->serial_number ? $paymentOrder->serial_number : 'N/A' }}</td>
                                <td>{{ $paymentOrder->order_number ? $paymentOrder->order_number : 'N/A' }}</td>
                                <td class="text-center">
                                    <span class="badge rounded-pill bg-{{ $paymentOrder->status === 'pending' ? 'warning' : ($paymentOrder->status === 'paid' ? 'success' : 'danger') }}">{{ ucfirst($paymentOrder->status) }}</span>
                                </td>
                                <td class="text-center">
                                    <a class="btn btn-sm btn-outline-primary" href="{{ route('paymentorder.show', Crypt::encryptString($paymentOrder->id)) }}" target="_blank" data-bs-toggle="tooltip" data-bs-title="View Details"><i class="fas fa-eye"></i> Details</a>
                                    {{-- <a href="#" onclick="showUpdatePaymentModal('{{ route('paymentorder.update', Crypt::encryptString($paymentOrder->id)) }}')" class="btn btn-sm btn-outline-primary @if($paymentOrder->status !== 'pending') disabled @endif" data-bs-toggle="tooltip" data-bs-title="Update Payment"><i class="fas fa-edit me-1"></i>Update Payment</a>
                                    <a href="{{ route('paymentorder.print', Crypt::encryptString($paymentOrder->id)) }}" target="_blank" class="btn btn-sm btn-outline-primary" data-bs-toggle="tooltip" data-bs-title="Print Order of Payment Template"><i class="fas fa-print "></i></a>
                                    <div class="btn-group" role="group" aria-label="Basic example">
                                        <a href="{{ route('paymentorder.download', Crypt::encryptString($paymentOrder->id)) }}" class="btn btn-sm btn-outline-primary {{ $paymentOrder->document ? '' : 'disabled' }}" data-bs-toggle="tooltip" data-bs-title="Download Signed Order of Payment"><i class="fas fa-file-download"></i></a>
                                        <a href="#" onclick="showUploadDocumentModal('{{ Crypt::encryptString($paymentOrder->id) }}')" class="btn btn-sm btn-outline-primary" data-bs-toggle="tooltip" data-bs-title="Update Signed Order of Payment"><i class="fas fa-upload "></i></a>
                                        <a href="{{ route('paymentorder.view', Crypt::encryptString($paymentOrder->id)) }}" target="_blank"  class="btn btn-sm btn-outline-primary" data-bs-toggle="tooltip" data-bs-title="View Signed Order of Payment"><i class="fas fa-eye "></i></a>
                                    </div> --}}
                                    @can('viewSignedBillingStatement', $paymentOrder)
                                        <a class="btn btn-sm btn-outline-primary" target="_blank" href="{{ route('paymentorder.viewBillingStatement', ['id' => Crypt::encryptString($paymentOrder->id)]) }}" {{ $paymentOrder->document ? '' : 'disabled' }} data-bs-toggle="tooltip" data-bs-title="Download Signed Order of Payment"><i class="fas fa-file-download me-1"></i>View Assessment of Fees and Charges</a>
                                    @endcan
                                    @can('viewSignedOop', $paymentOrder)
                                        <a class="btn btn-sm btn-outline-primary" target="_blank" href="{{ route('paymentorder.viewPaymentOrder', ['id' => Crypt::encryptString($paymentOrder->id)]) }}" {{ $paymentOrder->document ? '' : 'disabled' }} data-bs-toggle="tooltip" data-bs-title="Download Signed Order of Payment"><i class="fas fa-file-download me-1"></i>View Order of Payment</a>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="text-center">No records found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <br>
            {{ $paymentOrders->appends(request()->query())->links() }}
        </div>
    </div>
</div>

@include('components.updatePayment')

@endsection


@section('script-extra')
<script type="text/javascript">
    // $(document).ready(function() {
    //     $('.select2').select2();
    // });

    // $(function(){
    //     @if ($errors->updatePayment->any())
    //         $("#updatePaymentModal").modal("show");
    //     @endif
    // });


    // function generateBillNo() {
    //     const now = new Date();
    //     const year = now.getFullYear();
    //     const month = String(now.getMonth() + 1).padStart(2, '0');
    //     const day = String(now.getDate()).padStart(2, '0');
    //     const hour = String(now.getHours()).padStart(2, '0');
    //     const minute = String(now.getMinutes()).padStart(2, '0');
    //     const second = String(now.getSeconds()).padStart(2, '0');
    //     const milliseconds = String(now.getMilliseconds()).padStart(3, '0');
    //     const randomNumber = Math.floor(1000 + Math.random() * 9000); // 4-digit random number

    //     $('#bill_no').val(`${year}-${month}-${day}${hour}${minute}${second}${milliseconds}${randomNumber}`);
    // }

    
</script>
@endsection


