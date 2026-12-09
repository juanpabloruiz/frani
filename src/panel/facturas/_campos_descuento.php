<div class="mb-3">
    <label for="descuento" class="form-label">Descuento en pesos</label>
    <div class="input-group">
        <span class="input-group-text">$</span>
        <input type="number" id="descuento" name="descuento" class="form-control" min="0" step="0.01"
            value="<?= e(numero_limpio($descuentoImporte ?? null)) ?>">
    </div>
</div>

<div class="mb-3">
    <label for="descuento_porcentaje" class="form-label">Descuento en porcentaje</label>
    <div class="input-group">
        <span class="input-group-text">%</span>
        <input type="number" id="descuento_porcentaje" name="descuento_porcentaje"
            class="form-control" min="0" max="100" step="0.01" aria-describedby="ayudaDescuento"
            value="<?= e(numero_limpio($descuentoPorcentaje ?? null)) ?>">
    </div>
    <div id="ayudaDescuento" class="form-text">Usá uno de los dos campos de descuento.</div>
</div>
