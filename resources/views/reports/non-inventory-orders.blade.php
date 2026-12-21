@extends('layouts.zircos')
@section('title', 'Compras no inventariables')
@section('content')
<div class="container-fluid py-3">
    <h1 class="h3">Compras no inventariables</h1>
    <p class="text-muted">Importes ordenados. Las órdenes pendientes y canceladas no se suman al total.</p>
    <form method="get" class="row g-2 mb-3">
        <div class="col-md-2"><label class="form-label">Desde</label><input class="form-control" type="date" name="from" value="{{ $filters['from'] ?? '' }}"></div>
        <div class="col-md-2"><label class="form-label">Hasta</label><input class="form-control" type="date" name="to" value="{{ $filters['to'] ?? '' }}"></div>
        <div class="col-md-2"><label class="form-label">Estado</label><select class="form-select" name="state"><option value="">Todos</option>@foreach(['issued'=>'Emitidas','pending'=>'Pendientes','cancelled'=>'Canceladas'] as $key => $label)<option value="{{ $key }}" @selected(($filters['state'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></div>
        <div class="col-md-2"><label class="form-label">Centro</label><select class="form-select" name="center"><option value="">Todos</option>@foreach($centerOptions as $center)<option value="{{ $center->id }}" @selected((int) ($filters['center'] ?? 0) === $center->id)>{{ $center->name }}</option>@endforeach</select></div>
        <div class="col-md-2"><label class="form-label">Proveedor</label><select class="form-select" name="supplier"><option value="">Todos</option>@foreach($suppliers as $supplier)<option value="{{ $supplier->id }}" @selected((int) ($filters['supplier'] ?? 0) === $supplier->id)>{{ $supplier->company_name }}</option>@endforeach</select></div>
        <div class="col-md-2 align-self-end"><button class="btn btn-primary">Consultar</button></div>
    </form>
    @foreach($totals as $currency => $total)<div class="alert alert-info">{{ $currency }}: subtotal {{ number_format($total['subtotal'], 2) }} · IVA {{ number_format($total['iva'], 2) }} · total {{ number_format($total['total'], 2) }}</div>@endforeach
    <div class="table-responsive"><table class="table table-striped"><thead><tr><th>Fecha</th><th>Orden</th><th>Proveedor</th><th>Centro</th><th>Partida</th><th>Estado</th><th>Moneda</th><th>Subtotal</th><th>IVA</th><th>Total</th></tr></thead><tbody>
    @forelse($rows as $row)<tr><td>{{ $row['date']?->format('d/m/Y') }}</td><td>{{ $row['type'] }} {{ $row['order']->folio }}</td><td>{{ $row['order']->supplier?->company_name }}</td><td>{{ $row['center'] }}</td><td>{{ $row['description'] }}</td><td>{{ $row['state'] }}</td><td>{{ $row['currency'] }}</td><td>{{ number_format($row['subtotal'], 2) }}</td><td>{{ number_format($row['iva'], 2) }}</td><td>{{ number_format($row['total'], 2) }}</td></tr>@empty<tr><td colspan="10">Sin resultados</td></tr>@endforelse
    </tbody></table></div>
</div>
@endsection
