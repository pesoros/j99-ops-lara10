@extends('layouts.main', ['title' => $title ])

@section('content')
 
<div class="card">
  <div class="card-header">
      <h3 class="card-title">List {{ $title }}</h3>
      <div class="float-right">
        @if ($roleInfo->role_slug == 'super-user' || $roleInfo->role_slug == 'operational')
          @if (permissionCheck('add'))
            <a href="{{ url('letter/roadwarrant/add') }}" class="btn btn-secondary btn-sm">
              Buat SPJ AKAP
            </a>
            <button type="button" class="btn btn-default btn-sm" data-toggle="modal" data-target="#pariwisata-modal">
              Buat SPJ Pariwisata
            </button>
          @endif
        @endif
      </div>
  </div>
  <!-- /.card-header -->
  <div class="card-body">
    <form method="GET" action="{{ url('letter/roadwarrant') }}" class="form-inline mb-3">
      <label class="mr-2" for="filter-from">Tanggal pergi</label>
      <input type="date" id="filter-from" name="from" value="{{ $filterFrom }}" class="form-control form-control-sm mr-2">
      <label class="mr-2" for="filter-to">s/d</label>
      <input type="date" id="filter-to" name="to" value="{{ $filterTo }}" class="form-control form-control-sm mr-2">
      <button type="submit" class="btn btn-primary btn-sm mr-2">Filter</button>
      @if ($filterFrom || $filterTo)
        <a href="{{ url('letter/roadwarrant') }}" class="btn btn-default btn-sm">Reset</a>
        <span class="ml-3 text-muted">{{ count($list) }} SPJ pada rentang tanggal ini</span>
      @else
        <span class="text-muted">Tanpa filter: 1000 SPJ terbaru.</span>
      @endif
    </form>
    <table id="datatable-def" class="table table-bordered table-striped">
      <thead>
      <tr>
        <th>No</th>
        <th>Nomor SPJ</th>
        <th>Tanggal Pergi</th>
        <th>Kategori Bus</th>
        <th>Nama Bus</th>
        <th>Nama Driver</th>
        <th>Rekening SPJ</th>
        <th>Status</th>
        <th>Km Awal</th>
        <th>Km Akhir</th>
        <th>BBM</th>
        <th>Aksi</th>
      </tr>
      </thead>
      <tbody>
        @foreach ($list as $key => $value)
          <tr>
            <td width="20" class="text-center">{{ intval($key) + 1 }}</td>
            <td>{{ $value->numberid }}</td>
            <td>{{ $value->departure_date ? $value->departure_date : '-' }}</td>
            <td>{{ intval($value->category) === 1 ? 'AKAP' : 'Pariwisata' }}</td>
            <td>{{ $value->busname }} {{ $value->is_replacement_bus ? '(Bus Pengganti)' : '' }}</td>
            <td>
              Driver 1: {{ $value->driver_1_name ?: '-' }}
              @if ($value->driver_2_name)
                <br>
                Driver 2: {{ $value->driver_2_name }}
              @endif
            </td>
            <td>
              {{ $value->tfName }} {{ $value->tfSecondName }}
              <br>
              {{ $value->tfBank }} - {{ $value->tfNumber }}
            </td>
            <td>
              @if (intval($value->status) === 0)
                <span class="badge badge-light">Draft</span>   
              @elseif (intval($value->status) === 1)
                <span class="badge badge-secondary">Waiting to Marker</span>                                        
              @elseif (intval($value->status) === 2)
                <span class="badge badge-info">Marker</span>      
              @elseif (intval($value->status) === 3)
                <span class="badge badge-primary">Aktif</span>
              @elseif (intval($value->status) === 4)
                <span class="badge badge-success">Sudah di transfer</span>
              @elseif (intval($value->status) === 5)
                <span class="badge badge-danger">Perjalanan selesai</span>
              @elseif (intval($value->status) === 6)
                <span class="badge bg-orange">SPJ Selesai</span>
              @endif
            </td>
            <td>
              @if ($value->km_start)
                {{ $value->km_start }}
              @else
                -
              @endif
            </td>
            <td>
              @if ($value->km_end)
                {{ $value->km_end }}
              @else
                -
              @endif
            </td>
            <td>
              @php
                  $totaFuellNominal = collect($value->fuels)->sum('nominal');
              @endphp
              @if ($totaFuellNominal)
                {{ $totaFuellNominal }}
              @else
                -
              @endif
            </td>
            <td>
              <div class="btn-group btn-block">
                @if (permissionCheck('show')) <a href="{{ url('letter/roadwarrant/show/detail/'.$value->category.'/'.$value->uuid) }}" class="btn btn-warning btn-sm">Detail</a> @endif
                @if (intval($value->status) < 3)
                  @if (permissionCheck('edit')) <a href="{{ url('letter/roadwarrant/edit/'.$value->category.'/'.$value->uuid) }}" class="btn btn-success btn-sm">Edit</a> @endif
                  @if ($roleInfo->role_slug == 'super-user')
                    @if (permissionCheck('delete')) <a href="{{ url('letter/roadwarrant/delete/'.$value->category.'/'.$value->uuid) }}" onclick="return confirm('Apakah anda yakin akan menghapus SPJ ini?');" class="btn btn-danger btn-sm">Hapus</a> @endif
                  @endif
                @endif
              </div>
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
  <!-- /.card-body -->
</div>

<div class="modal fade" id="pariwisata-modal">
  <div class="modal-dialog modal-xl">
    <div class="modal-content">
      <div class="modal-header">
        <h4 class="modal-title">Pilih reservasi untuk membuat SPJ</h4>
        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true">&times;</span>
        </button>
      </div>
      <div class="modal-body">
        <table id="datatable-def" class="table table-bordered table-striped">
          <thead>
          <tr>
            <th>No</th>
            <th>Nomor booking</th>
            <th>Nama Bus</th>
            {{-- <th>Tujuan</th> --}}
            <th>Tanggal</th>
            <th>Aksi</th>
          </tr>
          </thead>
          <tbody>
            @foreach ($bookavailable as $key => $book)
              <tr>
                <td width="20" class="text-center">{{ intval($key) + 1 }}</td>
                <td>{{ $book->booking_code }}</td>
                <td>{{ $book->customer_name }}</td>
                {{-- <td>{{ $book->city_to }}</td> --}}
                <td>{{ dateTimeFormat($book->start_date) }} - {{ dateTimeFormat($book->finish_date) }}</td>
                <td>
                  <div class="btn-group btn-block">
                    @if (permissionCheck('add')) <a href="{{ url('letter/roadwarrant/add/'.$book->uuid) }}" class="btn btn-warning btn-sm">Buat SPJ</a> @endif
                  </div>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
      <div class="modal-footer justify-content-between">
        <button type="button" class="btn btn-success" data-dismiss="modal">Batal</button>
      </div>
    </div>
    <!-- /.modal-content -->
  </div>
  <!-- /.modal-dialog -->
</div>
 
@endsection
