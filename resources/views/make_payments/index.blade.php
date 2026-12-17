@extends('layouts.default')

{{-- Page title --}}
@section('title')
পেমেন্ট @parent
@stop

@section('content')
<!-- Content Header (Page header) -->
<!-- Main content -->
<div @class(['content'])>
    <div @class(['clearfix'])></div>

    @include('flash::message')

    <div @class(['clearfix'])></div>
    <div @class(['card']) width="88vw;">
        <section @class(['card-header'])>
            <h5 @class(['card-title', 'd-inline'])>পেমেন্ট তালিকা </h5>
            @if (Auth::guard('producer')->user())
                <span @class(['float-right'])>
                    <a @class(['btn', 'btn-primary', 'pull-right']) onclick="makePaymentModal()" >{{ __('messages.add_new') }}</a>
                </span>
            @endif
        </section>
        <div @class(['card-body'])>
            <div @class(['table-responsive'])>
                <table @class(['table', 'table-bordered', 'table-striped', 'table-hover'])>
                    <thead @class(['text-white']) style="background-color: #8dc542;">
                        <tr>
                            <th>{{ 'নং' }}</th>
                            <th>{{ 'নাম' }}</th>
                            <th>{{ __('messages.amount') }}</th>
                            <th>{{ 'ইনভয়েস' }}</th>
                            <th>{{ 'লেনদেন আইডি' }}</th>
                            <th>{{ 'পেমেন্ট মাধ্যম' }}</th>
                            <th>{{ 'অবস্থা' }}</th>
                            <th>{{ '​পর্যালোচনা' }}</th>
                            <th>{{ 'তারিখ' }}</th>
                            <th>{{ 'কার্যক্রম' }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($filmPackage as $key => $payment)
                        <tr>
                            <td>{{ ++$key ?? 'N/A' }}</td>
                            <td>{{ $payment->name ?? 'N/A' }}</td>
                            <td>{{ $payment->amount ?? 'N/A' }}</td>
                            <td><code>{{ $payment->trn_id ?? 'N/A' }}</code></td>
                            <td>
                                @if(!empty($payment->TrxID))
                                    <span style="font-family: monospace; font-size: 13px; color: #333;">{{ $payment->TrxID }}</span>
                                @else
                                    <span class="text-muted">N/A</span>
                                @endif
                            </td>
                            <td>{{ $payment->payment_method ?? 'N/A' }}</td>
                            <td><span @class(['badge', 'text-white']) style="background-color: #8dc542;">{{ $payment->status ?? 'N/A' }}</span></td>
                            <td><span @class(['badge', 'text-white']) style="background-color: #8dc542;">{{ $payment->review_status ?? 'N/A' }}</span></td>
                            <td>{{ $payment->updated_at ? $payment->updated_at->format('M d, Y') : 'N/A' }}</td>

                            @php
                                if ($payment->type == 'booking') {
                                    $routeName = 'booking.invoice';
                                } elseif ($payment->type == 'package') {
                                    $routeName = 'package.invoice';
                                }
                            @endphp

                            <td>
                                <div @class(['dropdown'])>
                                    <button @class(['btn', 'btn-outline-primary', 'btn-xs', 'dropdown-toggle']) type="button" id="dropdownMenuButton" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false"> অ্যাকশন </button>
                                    <div @class(['dropdown-menu']) aria-labelledby="dropdownMenuButton">

                                        <li class="nav-item">
                                            <a href="{{ route('makePayments.show', secure_hash_id($payment->id)) }}" class="dropdown-item"> <i class="im im-icon-Eye" data-toggle="tooltip" data-placement="top" title="Payment Confirm"></i> দেখুন </a>
                                        </li>

                                        <li class="nav-item">
                                            <a target="_blank" href="{{ route($routeName, secure_hash_id($payment->id)) }}" class="dropdown-item"> <i class="im im-icon-Eye" data-toggle="tooltip" data-placement="top" title="Payment Confirm"></i> চালান </a>
                                        </li>

                                        @if ($payment->status == 'pending' && Auth::guard('producer')->check())
                                            <li @class(['nav-item'])>
                                                <a href="{{ route('make_repayment', ['payment_id' => $payment->trn_id]) }}" @class(['dropdown-item'])> <i @class(['im', 'im-icon-Pen']) data-toggle="tooltip" data-placement="top" title="Payment Confirm"></i> পেমেন্ট করুন </a>
                                            </li>
                                        @endif

                                        @if (in_array(strtolower($payment->status), ['refound', 'refund']))
                                        @if (!Auth::guard('producer')->check())
                                        <li class="nav-item">
                                            <form action="{{ route('makePayments.pushRefundAccounting', secure_hash_id($payment->id)) }}" method="POST" style="margin: 0;" onsubmit="return confirm('আপনি কি এই রিফান্ড রেকর্ডটি BFDC Accounting-এ পুশ করতে চান?');">
                                                @csrf
                                                <button type="submit" class="dropdown-item text-danger" style="background: none; border: none; width: 100%; text-align: left; padding: 0.25rem 1.5rem; cursor: pointer;">
                                                    <i class="im im-icon-Upload"></i> রিফান্ড পুশ করুন
                                                </button>
                                            </form>
                                        </li>
                                        @endif
                                        @endif

                                        @if ($payment->status == 'success')
                                        <li @class(['nav-item'])>
                                            <a target="_blank" href="{{ route('filmApplications.single_payment_receipt', secure_hash_id($payment->id)) }}" class="dropdown-item">
                                                <i class="im im-icon-Receipt"></i> {{ 'পেমেন্ট স্লিপ' }}
                                            </a>
                                        </li>
                                        @if (!Auth::guard('producer')->check())
                                        <li class="nav-item">
                                            <form action="{{ route('makePayments.pushAccounting', secure_hash_id($payment->id)) }}" method="POST" style="margin: 0;" onsubmit="return confirm('আপনি কি এই পেমেন্ট তথ্যটি BFDC Accounting-এ পুশ করতে চান?');">
                                                @csrf
                                                <button type="submit" class="dropdown-item text-primary" style="background: none; border: none; width: 100%; text-align: left; padding: 0.25rem 1.5rem; cursor: pointer;">
                                                    <i class="im im-icon-Upload"></i> অ্যাকাউন্টিংয়ে পুশ করুন
                                                </button>
                                            </form>
                                        </li>
                                        @endif
                                        @if (Auth::guard('producer')->check())
                                        <li @class(['nav-item'])>
                                            <a target="_blank" href="{{ route('pay.cancel.request', Crypt::encrypt($payment->id)) }}" class="dropdown-item text-danger">
                                                <i class="im im-icon-Close"></i> {{ 'পেমেন্ট বাতিল করুন' }}
                                            </a>
                                        </li>
                                        @endif
                                        @endif

                                        @if ($payment->review_status == 'success' && !Auth::guard('producer')->check())
                                        <li @class(['nav-item'])>
                                            <a href="{{ route('makePayments.forward', [$payment->id, 'additional_director_finance']) }}" @class(['dropdown-item'])> <i @class(['im', 'im-icon-Pen']) data-toggle="tooltip" data-placement="top" title="Payment Confirm"></i> পেমেন্ট নিশ্চিত করুন </a>
                                        </li>
                                        @endif
                                    </div>
                                </div>

                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="6" @class(['text-center'])>{{ 'কোনও পেমেন্ট রেকর্ড পাওয়া যায়নি' }}</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Modal -->
<div @class(['modal', 'fade']) id="makePaymentCitizen" tabindex="-1" role="dialog" aria-labelledby="makePaymentModalTitle"
    aria-hidden="true">
    <div @class(['modal-dialog', 'modal-dialog-centered']) role="document">
        <div @class(['modal-content'])>
            <div @class(['modal-header'])>
                <h5 @class(['modal-title']) id="makePaymentModalTitle">{{ __('messages.select_package') }}</h5>
                <button type="button" @class(['close']) data-dismiss="modal" aria-label="Close"
                    onclick="$('#makePaymentCitizen').modal('hide')">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div @class(['modal-body'])>
                <div @class(['col-md-12']) style="display: flex;flex-wrap: wrap;gap: 47px;">
                    @php
                        $packages = \App\Models\Package::all();
                    @endphp

                    @foreach ($packages as $package)
                    <!-- From Uiverse.io by Bodyhc -->
                    <div @class(['checkbox-wrapper-16'])>
                        <label @class(['checkbox-wrapper'])>
                            <input @class(['checkbox-input']) type="radio" name="package_id" value="{{ $package->id }}">
                            <span @class(['checkbox-tile'])>
                                <span @class(['checkbox-icon'])>
                                    <svg viewBox="0 0 256 256" fill="currentColor" height="192" width="192"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <rect fill="none" height="256" width="256"></rect>
                                        <polygon stroke-width="12" stroke-linejoin="round" stroke-linecap="round"
                                            stroke="currentColor" fill="none"
                                            points="72 40 184 40 240 104 128 224 16 104 72 40"></polygon>
                                        <polygon stroke-width="12" stroke-linejoin="round" stroke-linecap="round"
                                            stroke="currentColor" fill="none"
                                            points="177.091 104 128 224 78.909 104 128 40 177.091 104"></polygon>
                                        <line stroke-width="12" stroke-linejoin="round" stroke-linecap="round"
                                            stroke="currentColor" fill="none" y2="104" x2="240" y1="104" x1="16"></line>
                                    </svg>
                                </span>
                                <span @class(['checkbox-label'])>{{ $package->name }}</span>
                            </span>
                        </label>
                    </div>
                    @endforeach

                </div>
            </div>
            <div @class(['modal-footer'])>
                <button type="button" @class(['btn', 'btn-secondary']) onclick="$('#makePaymentCitizen').modal('hide')"
                    data-dismiss="modal">{{ __('messages.close') }}</button>
                <button type="button" @class(['btn', 'btn-primary']) onclick="submitPayment()">{{ __('messages.save_changes') }}</button>
            </div>
        </div>
    </div>
</div>

@endsection


@section('scripts')
    <script>
        function makePaymentModal() {
            $('#makePaymentCitizen').modal('show');
        }
        function submitPayment() {
            const checkedPackageId = $('input[name="package_id"]:checked').val();
            window.location.href = `{{ route('makePayments.make_payment', [':package_id']) }}`.replace(':package_id', checkedPackageId);
        }
    </script>
@endsection
