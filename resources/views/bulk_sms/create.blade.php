@extends('layouts.app')

@section('title', __('Send Bulk SMS'))

@section('content')
    <div class="app-title">
        <div>
            <h1><i class="fa fa-paper-plane"></i> {{ __('Send Bulk SMS') }}</h1>
            <p>{{ __('Message church members, guests and temporary members at once') }}</p>
        </div>
    </div>
    <div class="row">
        <div class="col-md-8">
            <div class="tile">
                <h3 class="tile-title">{{ __('Compose Bulk Message') }}</h3>
                <div class="tile-body">
                    @if(session('error'))
                        <div class="alert alert-danger">{{ session('error') }}</div>
                    @endif
                    <form action="{{ route('bulk-sms.store') }}" method="POST"
                        data-swal-confirm="{{ __('Are you sure you want to send this bulk SMS?') }}">
                        @csrf

                        <div class="form-group">
                            <label class="control-label">{{ __('Target Audience') }}</label>
                            <div class="form-check">
                                <label class="form-check-label">
                                    <input class="form-check-input" type="radio" name="target" value="all" {{ old('target', 'all') === 'all' ? 'checked' : '' }} onchange="toggleTarget('all')">
                                    {{ __('Everyone in the system') }}
                                </label>
                            </div>
                            <small class="form-text text-muted d-block mb-2">{{ __('Sends to church members, guests and temporary members who have a phone number.') }}</small>
                            <div class="form-check">
                                <label class="form-check-label">
                                    <input class="form-check-input" type="radio" name="target" value="department" {{ old('target') === 'department' ? 'checked' : '' }} onchange="toggleTarget('department')">
                                    {{ __('Specific Department') }}
                                </label>
                            </div>
                            <div class="form-check">
                                <label class="form-check-label">
                                    <input class="form-check-input" type="radio" name="target" value="member" {{ old('target') === 'member' ? 'checked' : '' }} onchange="toggleTarget('member')">
                                    {{ __('Specific people') }}
                                </label>
                            </div>
                        </div>

                        <div class="form-group" id="department-select" style="display: none;">
                            <label class="control-label">{{ __('Select Department') }}</label>
                            <select class="form-control" name="department_id">
                                <option value="">-- {{ __('Choose a Department') }} --</option>
                                @foreach($departments as $dept)
                                    <option value="{{ $dept->id }}" {{ (string) old('department_id') === (string) $dept->id ? 'selected' : '' }}>{{ $dept->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="form-group" id="member-select" style="display: none;">
                            <label class="control-label">{{ __('Select people') }}</label>
                            <select class="form-control" name="recipient_keys[]" multiple style="height: 220px;">
                                @foreach($people as $person)
                                    <option value="{{ $person['key'] }}" {{ collect(old('recipient_keys', []))->contains($person['key']) ? 'selected' : '' }}>
                                        {{ $recipients->optionLabel($person) }}
                                    </option>
                                @endforeach
                            </select>
                            <small class="form-text text-muted">{{ __('Church members, guests and temporary members are listed here. Hold Ctrl (or Cmd on Mac) to select more than one.') }}</small>
                        </div>

                        <div class="form-group">
                            <label class="control-label">{{ __('Message') }}</label>
                            <textarea class="form-control" name="message" rows="5" required
                                placeholder="{{ __('Type the broadcast SMS content here...') }}">{{ old('message') }}</textarea>
                        </div>

                        <div class="form-group mt-4">
                            <button class="btn btn-primary" type="submit"><i
                                    class="fa fa-fw fa-lg fa-paper-plane"></i>{{ __('Send Broadcast Now') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
        <script>
            function toggleTarget(target) {
                document.getElementById('department-select').style.display = target === 'department' ? 'block' : 'none';
                document.getElementById('member-select').style.display = target === 'member' ? 'block' : 'none';
            }

            toggleTarget(@json(old('target', 'all')));
        </script>
    @endpush
@endsection
