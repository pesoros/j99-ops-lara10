{{-- Close one complaint without an SPK. A button sets the form action:
     <button class="js-close-complaint" data-url="..." data-label="...">. --}}
<div class="modal fade" id="close-complaint-modal">
  <div class="modal-dialog">
    <form method="post" id="close-complaint-form">
      @csrf
      <div class="modal-content">
        <div class="modal-header">
          <h4 class="modal-title">Tutup keluhan tanpa SPK</h4>
          <button type="button" class="close" data-dismiss="modal" aria-label="Tutup">
            <span aria-hidden="true">&times;</span>
          </button>
        </div>
        <div class="modal-body">
          <p class="text-muted" id="close-complaint-label"></p>
          <div class="form-group">
            <label for="close-action-status">Penanganan</label>
            <select class="form-control" id="close-action-status" name="action_status" required>
              @foreach ($actions as $action)
                <option value="{{ $action->id }}" @selected(old('action_status') == $action->id)>{{ $action->name }}</option>
              @endforeach
            </select>
          </div>
          <div class="form-group">
            <label for="close-action-description">Keterangan</label>
            <textarea class="form-control" id="close-action-description" name="action_description" rows="3" minlength="5" maxlength="200" required placeholder="Apa yang dikerjakan, oleh siapa">{{ old('action_description') }}</textarea>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-default" data-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-danger">Tutup keluhan</button>
        </div>
      </div>
    </form>
  </div>
</div>
@push('extra-scripts')
<script type="text/javascript">
  $(function () {
    $(document).on('click', '.js-close-complaint', function () {
      $('#close-complaint-form').attr('action', $(this).data('url'));
      $('#close-complaint-label').text($(this).data('label'));
      $('#close-complaint-modal').modal('show');
    });
  });
</script>
@endpush
