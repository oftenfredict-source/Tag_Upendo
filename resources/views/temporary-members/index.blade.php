@extends('layouts.app')

@section('title', __('Temporary members'))

@section('content')
    <div class="app-title">
        <div>
            <h1><i class="fa fa-user-plus"></i> {{ __('Temporary members') }}</h1>
            <p>{{ __('Register people with name and phone only, then send them SMS') }}</p>
        </div>
        <ul class="app-breadcrumb breadcrumb">
            <li class="breadcrumb-item">{{ __('Members') }}</li>
            <li class="breadcrumb-item">{{ __('Temporary members') }}</li>
        </ul>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}
            <button type="button" class="close" data-dismiss="alert"><span>&times;</span></button>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show">{{ session('error') }}
            <button type="button" class="close" data-dismiss="alert"><span>&times;</span></button>
        </div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0 pl-3">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="row mb-3">
        <div class="col-md-4">
            <div class="widget-small primary coloured-icon">
                <i class="icon fa fa-users fa-3x"></i>
                <div class="info">
                    <h4>{{ __('Temporary members') }}</h4>
                    <p><b>{{ number_format($total) }}</b></p>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-4 mb-4">
            <div class="tile">
                <h3 class="tile-title"><i class="fa fa-plus"></i> {{ __('Register temporary member') }}</h3>
                <div class="tile-body">
                    @if(auth()->user()->hasPermission('members'))
                    <form method="POST" action="{{ route('temporary-members.store') }}">
                        @csrf
                        <div class="form-group">
                            <label class="control-label">{{ __('Full name') }} <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control" value="{{ old('name') }}" required
                                placeholder="{{ __('Enter full name') }}">
                        </div>
                        <div class="form-group">
                            <label class="control-label">{{ __('Phone') }} <span class="text-danger">*</span></label>
                            <input type="text" name="phone_number" class="form-control" value="{{ old('phone_number') }}" required
                                placeholder="07XXXXXXXX">
                        </div>
                        <div class="form-group">
                            <label class="control-label">{{ __('Notes') }}</label>
                            <textarea name="notes" rows="2" class="form-control" placeholder="{{ __('Optional notes') }}">{{ old('notes') }}</textarea>
                        </div>
                        <button class="btn btn-primary btn-block" type="submit">
                            <i class="fa fa-save"></i> {{ __('Save') }}
                        </button>
                    </form>
                    @else
                        <p class="text-muted mb-0">{{ __('You do not have permission to register temporary members.') }}</p>
                    @endif
                </div>
            </div>

            @if($total > 0 && (auth()->user()->hasPermission('sms') || auth()->user()->hasPermission('members')))
            <div class="tile">
                <h3 class="tile-title"><i class="fa fa-paper-plane"></i> {{ __('Send SMS') }}</h3>
                <div class="tile-body">
                    <form method="POST" action="{{ route('temporary-members.bulk-sms') }}" id="temporaryBulkSmsForm"
                        data-swal-confirm="{{ __('Send SMS to the selected temporary members?') }}">
                        @csrf
                        <p class="text-muted small">{{ __('Select people from the list, or send to everyone on this page.') }}</p>
                        <div class="form-group">
                            <label class="control-label">{{ __('Message') }} <span class="text-danger">*</span></label>
                            <textarea name="message" rows="4" class="form-control" required
                                placeholder="{{ __('Type the SMS message here...') }}">{{ old('message') }}</textarea>
                        </div>
                        <div id="temporaryBulkSmsIds"></div>
                        <button class="btn btn-primary btn-block" type="submit">
                            <i class="fa fa-paper-plane"></i> {{ __('Send SMS') }}
                        </button>
                    </form>
                </div>
            </div>
            @endif
        </div>

        <div class="col-lg-8 mb-4">
            <div class="tile">
                <h3 class="tile-title"><i class="fa fa-list"></i> {{ __('Temporary member list') }}</h3>
                <div class="tile-body">
                    <form method="GET" action="{{ route('temporary-members.index') }}" class="mb-3">
                        <div class="row">
                            <div class="col-md-8">
                                <input type="text" name="search" class="form-control" value="{{ request('search') }}"
                                    placeholder="{{ __('Search name or phone...') }}">
                            </div>
                            <div class="col-md-4">
                                <button class="btn btn-primary" type="submit"><i class="fa fa-search"></i> {{ __('Search') }}</button>
                                @if(request('search'))
                                    <a href="{{ route('temporary-members.index') }}" class="btn btn-outline-secondary">{{ __('Clear') }}</a>
                                @endif
                            </div>
                        </div>
                    </form>

                    <div class="table-responsive">
                        <table class="table table-hover table-bordered mb-0">
                            <thead class="thead-light">
                                <tr>
                                    <th width="40">
                                        <input type="checkbox" id="selectAllTemporaryMembers" title="{{ __('Select all') }}">
                                    </th>
                                    <th>{{ __('Name') }}</th>
                                    <th>{{ __('Phone') }}</th>
                                    <th>{{ __('Last SMS') }}</th>
                                    <th width="150">{{ __('Actions') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($temporaryMembers as $member)
                                    <tr>
                                        <td>
                                            <input type="checkbox" class="js-temporary-member" value="{{ $member->id }}">
                                        </td>
                                        <td>
                                            <strong>{{ $member->name }}</strong>
                                            @if($member->notes)
                                                <br><small class="text-muted">{{ $member->notes }}</small>
                                            @endif
                                        </td>
                                        <td>{{ $member->phone_number }}</td>
                                        <td>{{ $member->last_sms_at?->format('d/m/Y H:i') ?? '—' }}</td>
                                        <td class="text-nowrap">
                                            @if(auth()->user()->hasPermission('sms') || auth()->user()->hasPermission('members'))
                                            <button type="button" class="btn btn-sm btn-success" data-toggle="modal"
                                                data-target="#smsTemporary{{ $member->id }}" title="{{ __('Send SMS') }}">
                                                <i class="fa fa-commenting-o"></i>
                                            </button>
                                            @endif
                                            @if(auth()->user()->hasPermission('members'))
                                            <button type="button" class="btn btn-sm btn-warning" data-toggle="modal"
                                                data-target="#editTemporary{{ $member->id }}" title="{{ __('Edit') }}">
                                                <i class="fa fa-pencil"></i>
                                            </button>
                                            <form method="POST" action="{{ route('temporary-members.destroy', $member) }}" class="d-inline"
                                                data-swal-confirm="{{ __('Delete this temporary member?') }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-danger" title="{{ __('Delete') }}">
                                                    <i class="fa fa-trash"></i>
                                                </button>
                                            </form>
                                            @endif
                                        </td>
                                    </tr>

                                    <div class="modal fade" id="smsTemporary{{ $member->id }}" tabindex="-1" role="dialog">
                                        <div class="modal-dialog" role="document">
                                            <div class="modal-content">
                                                <form method="POST" action="{{ route('temporary-members.sms', $member) }}">
                                                    @csrf
                                                    <div class="modal-header">
                                                        <h5 class="modal-title">{{ __('Send SMS') }} — {{ $member->name }}</h5>
                                                        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
                                                    </div>
                                                    <div class="modal-body">
                                                        <p class="text-muted">{{ $member->phone_number }}</p>
                                                        <div class="form-group mb-0">
                                                            <label>{{ __('Message') }}</label>
                                                            <textarea name="message" rows="4" class="form-control" required></textarea>
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-secondary" data-dismiss="modal">{{ __('Cancel') }}</button>
                                                        <button type="submit" class="btn btn-primary">{{ __('Send SMS') }}</button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="modal fade" id="editTemporary{{ $member->id }}" tabindex="-1" role="dialog">
                                        <div class="modal-dialog" role="document">
                                            <div class="modal-content">
                                                <form method="POST" action="{{ route('temporary-members.update', $member) }}">
                                                    @csrf
                                                    @method('PUT')
                                                    <div class="modal-header">
                                                        <h5 class="modal-title">{{ __('Edit temporary member') }}</h5>
                                                        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
                                                    </div>
                                                    <div class="modal-body">
                                                        <div class="form-group">
                                                            <label>{{ __('Full name') }}</label>
                                                            <input type="text" name="name" class="form-control" required value="{{ $member->name }}">
                                                        </div>
                                                        <div class="form-group">
                                                            <label>{{ __('Phone') }}</label>
                                                            <input type="text" name="phone_number" class="form-control" required value="{{ $member->phone_number }}">
                                                        </div>
                                                        <div class="form-group mb-0">
                                                            <label>{{ __('Notes') }}</label>
                                                            <textarea name="notes" rows="2" class="form-control">{{ $member->notes }}</textarea>
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-secondary" data-dismiss="modal">{{ __('Cancel') }}</button>
                                                        <button type="submit" class="btn btn-primary">{{ __('Save changes') }}</button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                @empty
                                    <tr>
                                        <td colspan="5" class="text-center text-muted py-4">{{ __('No temporary members yet.') }}</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="d-flex justify-content-center mt-3">{{ $temporaryMembers->links() }}</div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
(function () {
    var selectAll = document.getElementById('selectAllTemporaryMembers');
    var form = document.getElementById('temporaryBulkSmsForm');
    var idsBox = document.getElementById('temporaryBulkSmsIds');

    if (selectAll) {
        selectAll.addEventListener('change', function () {
            document.querySelectorAll('.js-temporary-member').forEach(function (box) {
                box.checked = selectAll.checked;
            });
        });
    }

    if (form && idsBox) {
        form.addEventListener('submit', function () {
            idsBox.innerHTML = '';
            var selected = document.querySelectorAll('.js-temporary-member:checked');
            var source = selected.length ? selected : document.querySelectorAll('.js-temporary-member');
            source.forEach(function (box) {
                var input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'temporary_member_ids[]';
                input.value = box.value;
                idsBox.appendChild(input);
            });
        });
    }
})();
</script>
@endpush
