function configurarDescuentosVenta(totalField, updateDeuda) {
    const descuentoField = document.getElementById("descuento");
    const descuentoPorcentajeField = document.getElementById("descuento_porcentaje");

    function updateTotal() {
        const subtotalCentavos = Array.from(document.querySelectorAll(".subtotal"))
            .reduce((sum, input) => sum + Math.round(Number(input.value) * 100), 0);
        const porcentaje = Math.min(100, Math.max(0, Number(descuentoPorcentajeField.value)));
        const descuentoCentavos = porcentaje > 0
            ? Math.round(subtotalCentavos * Math.round(porcentaje * 100) / 10000)
            : Math.round(Math.max(0, Number(descuentoField.value)) * 100);
        descuentoField.max = (subtotalCentavos / 100).toFixed(2);
        totalField.value = (Math.max(0, subtotalCentavos - descuentoCentavos) / 100).toFixed(2);
        updateDeuda();
    }

    descuentoField.addEventListener("input", () => {
        if (descuentoField.value !== '') descuentoPorcentajeField.value = '';
        updateTotal();
    });
    descuentoPorcentajeField.addEventListener("input", () => {
        if (descuentoPorcentajeField.value !== '') descuentoField.value = '';
        updateTotal();
    });

    updateTotal();
    return updateTotal;
}
