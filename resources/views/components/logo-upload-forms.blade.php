@props(['storeUrl', 'destroyUrl'])
{{-- Target forms for <x-logo-upload>; place outside any other form. --}}
<form id="logo-form" method="POST" action="{{ $storeUrl }}" enctype="multipart/form-data" class="hidden">@csrf</form>
<form id="logo-delete-form" method="POST" action="{{ $destroyUrl }}" class="hidden"
      data-confirm="Logo entfernen? Die Seiten zeigen dann wieder nur den Namen." data-confirm-ok="Entfernen" data-confirm-danger>
    @csrf @method('DELETE')
</form>
