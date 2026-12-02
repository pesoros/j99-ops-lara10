@extends('layouts.main', ['title' => $title ])

@section('content')
@if (session('success'))
  <div class="alert alert-success alert-dismissible">
  <button type="button" class="close" data-dismiss="alert" aria-hidden="true">×</button>
  <h5><i class="icon fas fa-check"></i> Berhasil!</h5>
  {{ session('success') }}
  </div>
@endif
@if (session('failed') || $errors->any())
  <div class="alert alert-danger alert-dismissible">
  <button type="button" class="close" data-dismiss="alert" aria-hidden="true">&times;</button>
  <h5><i class="icon fas fa-ban"></i> Gagal!</h5>
  {{ session('failed') ?: $errors->first() }}
  </div>
@endif

<div class="card">
  <div class="card-header">
    <ul class="nav nav-pills float-left">
      <li class="nav-item"><a class="nav-link {{ $closed ? '' : 'active' }}" href="{{ url('letter/complaint') }}">Keluhan aktif</a></li>
      <li class="nav-item"><a class="nav-link {{ $closed ? 'active' : '' }}" href="{{ url('letter/complaint?status=closed') }}">Sudah ditutup</a></li>
    </ul>
    @if (permissionCheck('show'))
    <form class="form-inline float-right" onsubmit="if (this.bus.value) { window.location = '{{ url('letter/complaint/show/detail') }}/' + this.bus.value; } return false;">
      <select name="bus" class="form-control form-control-sm select2bs4 mr-2" style="min-width:260px">
        <option value="">Pilih bus untuk tambah keluhan / buat SPK</option>
        @foreach ($buses as $bus)
          <option value="{{ $bus->uuid }}">{{ $bus->name }} | {{ $bus->registration_number }}</option>
        @endforeach
      </select>
      <button type="submit" class="btn btn-sm btn-primary">Buka bus</button>
    </form>
    @endif
  </div>
  <div class="card-body">
    <table id="datatable-def" class="table table-bordered table-striped">
      <thead>
      <tr>
        <th>No</th>
        <th>Tanggal lapor</th>
        <th>Bus</th>
        <th>Bagian</th>
        <th>Keluhan</th>
        @if ($closed)
          <th>Penanganan</th>
          <th>Ditutup</th>
        @else
          <th>SPK</th>
          <th>Aksi</th>
        @endif
      </tr>
      </thead>
      <tbody>
        @foreach ($list as $key => $value)
          <tr>
            <td width="20" class="text-center">{{ intval($key) + 1 }}</td>
            <td data-order="{{ $value->created_at }}">{{ dateFormat($value->created_at) }}</td>
            <td>{{ $value->bus_name ?? '-' }} | {{ $value->bus_plate }}</td>
            <td>{{ $value->areaname }} | {{ $value->scopename }} | {{ $value->areacode }}-{{ $value->scopecode }}</td>
            <td>{{ $value->description }}</td>
            @if ($closed)
              <td>{{ $value->action_name ?? '-' }}@if ($value->action_description)<br><small class="text-muted">{{ $value->action_description }}</small>@endif</td>
              <td>
                @if ($value->done_numberid)
                  Lewat SPK {{ $value->done_numberid }}
                @else
                  Tanpa SPK{{ $value->closed_by_name ? ' oleh ' . $value->closed_by_name : '' }}
                @endif
                @if ($value->closed_at)<br><small class="text-muted">{{ dateFormat($value->closed_at) }}</small>@endif
              </td>
            @else
              <td>{{ $value->numberid ?? '-' }}</td>
              <td>
                <div class="btn-group">
                  @if (permissionCheck('show')) <a href="{{ url('letter/complaint/show/detail/'.$value->bus_uuid) }}" class="btn btn-warning btn-sm">Detail bus</a> @endif
                  @if (permissionCheck('edit') && !$value->numberid)
                    <button type="button" class="btn btn-danger btn-sm js-close-complaint"
                      data-url="{{ url('letter/complaint/close/'.$value->uuid) }}"
                      data-label="{{ $value->bus_name }} · {{ $value->scopename }} · {{ $value->description }}">Tutup</button>
                  @endif
                </div>
              </td>
            @endif
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
</div>

@if (!$closed && permissionCheck('edit'))
  @include('letter::complaint._close_modal')
@endif
@endsection
