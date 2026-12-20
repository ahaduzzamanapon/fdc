<div class="table-responsive">
    <table class="table table_data" id="producers-table">
        <thead>
            <tr>
                <th>{{ __('messages.sl_label') }}</th>
                <th>{{ __('messages.organization_name') }}</th>
                <th>{{ __('messages.phone_number') }}</th>
                <th>{{ __('messages.email') }}</th>
                <th>{{ __('messages.status') }}</th>
                <th>{{ __('messages.action') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($producers as $key => $producer)
                <tr>
                    <td>{{ $key + 1 }}</td>
                    <td>{{ $producer->organization_name }}</td>

                    <td>{{ $producer->phone_number }}</td>
                    <td>{{ $producer->email }}</td>

                    <td>
                        @if($producer->status == 'active')
                            {{ __('messages.active') }}
                        @elseif($producer->status == 'inactive')
                            {{ __('messages.inactive') }}
                        @elseif($producer->status == 'verified')
                            {{ __('messages.verified') }}
                        @elseif($producer->status == 'approved')
                            {{ __('messages.approved') }}
                        @elseif($producer->status == 'rejected')
                            {{ __('messages.rejected') }}
                        @else
                            {{ $producer->status }}
                        @endif
                    </td>
                    <td>
                        <div class="dropdown">
                            <button class="btn btn-outline-primary btn-xs dropdown-toggle" type="button"
                                id="dropdownMenuButton" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                {{ __('messages.action_label') }}
                            </button>
                            <div class="dropdown-menu" aria-labelledby="dropdownMenuButton">
                                <a class="dropdown-item" href="{{ route('producers.show', [secure_hash_id($producer->id)]) }}">
                                    <i class="im im-icon-Eye" data-placement="top" title="{{ __('messages.view') }}"></i> {{ __('messages.view_label') }}
                                </a>
                                <a class="dropdown-item" href="{{ route('producers.edit', [secure_hash_id($producer->id)]) }}">
                                    <i class="im im-icon-Pen" data-toggle="tooltip" data-placement="top" title="{{ __('messages.edit') }}"></i> {{ __('messages.edit') }}
                                </a>
                                {!! Form::open(['route' => ['producers.destroy', secure_hash_id($producer->id)], 'method' => 'delete', 'style' => 'margin: 0;']) !!}
                                    {!! Form::button('<i class="im im-icon-Remove"></i> ' . __('messages.delete'), [
                                        'type' => 'submit',
                                        'class' => 'dropdown-item text-danger',
                                        'style' => 'background: none; border: none; width: 100%; text-align: left; cursor: pointer;',
                                        'onclick' => "return confirm('" . __('messages.are_you_sure') . "')"
                                    ]) !!}
                                {!! Form::close() !!}
                            </div>
                        </div>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
