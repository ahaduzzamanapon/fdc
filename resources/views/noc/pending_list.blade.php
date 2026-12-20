@extends('layouts.default')

{{-- Page title --}}
@section('title')
NOC তালিকা
@stop

@section('content')
    <!-- Content Header (Page header) -->
    <!-- Main content -->
    <div class="content">
        <div class="clearfix"></div>

        @if(session('success'))
            <div class="alert alert-success">
                {{ session('success') }}
            </div>
        @endif

        @if(session('error'))
            <div class="alert alert-danger">
                {{ session('error') }}
            </div>
        @endif

        <div class="clearfix"></div>
        <div class="card" width="88vw;">
            <section class="card-header">
                <h5 class="card-title d-inline">NOC আবেদন তালিকা</h5>
            </section>

            <div class="card-body table-responsive">
                <div class="table-responsive">
                    <table class="table table_data" id="">
                        <thead>
                        <tr>
                            <th>{{ __('messages.sl_label') }}</th>
                            <th>Registration No</th>
                            <th>Status</th>
                            <th>Name</th>
                            <th>Producer</th>
                            <th>Publish Date</th>
                            <th>Full Name</th>
                            <th>Designation</th>
                            <th>Action</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($nocs as $key => $noc)
                            <tr>
                                <td>{{ ++$key }}</td>
                                <td>{{ $noc->token }}</td>
                                <td>{{ $noc->status }}</td>
                                <td>{{ $noc->name }}</td>
                                <td>{{ $noc->producer }}</td>
                                <td>{{ date('d-m-Y', strtotime($noc->publish_date)) ?? '' }}</td>
                                <td>{{ $noc->full_name }}</td>
                                <td>{{ $noc->designation }}</td>
                                <td>
                                    <a href="{{ route('nocApplication.forward', $noc->id) }}" class="btn btn-sm btn-info"> Action </a>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
