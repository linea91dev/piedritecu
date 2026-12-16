<?php
    $user_id = $this->session->userdata('login_user_id');
    $branch_id = $this->session->userdata('branch_id');
    $moneda = $this->crud_model->get_info("moneda");
    $this->crud_model->ensure_delivery_items_table();
    setlocale(LC_TIME, "spanish");
    $sale = $this->db->get_where('sales', array('code' => $param2))->result_array();
    foreach ($sale as $row):
    $lines = $this->crud_model->get_sale_shipping_lines($row['code']);
    $trips_done = $this->crud_model->count_sale_delivery_trips($row['code']);
    $flete_venta = $this->crud_model->sale_freight_total($row['code']);
    $flete_asignado = $this->crud_model->sale_freight_allocated($row['code']);
    $flete_restante = $this->crud_model->sale_freight_remaining($row['code']);
    $tipo_pago = ((int)$row['credito'] === 1) ? 'Crédito' : 'Contado';
    $employees = $this->db->get_where('admin', array('type' => '2', 'status' => 1))->result_array();
    $transports = $this->db->get_where('transport', array('status' => 1, 'branch_id' => $branch_id))->result_array();
    $companies = $this->db->get_where('delivery_company', array('status'=>1))->result_array();
    $actual = date("Y-m-d").'T'.date('H:i');
?>
<div class="onboarding-content with-gradient">
    <form class="form" action="<?php echo base_url().'admin/entregas/create';?>" method="POST" id="form_entrega_parcial" onsubmit="return validarEntregaParcial();">
        <div class="row">
            <div class="col-sm-12">
                <div class="alert alert-custom alert-light-primary" role="alert">
                    <div class="alert-icon"><i class="flaticon2-delivery-package text-primary"></i></div>
                    <div class="alert-text">
                        Puedes registrar <b>uno o varios viajes</b> en esta entrega, cada uno con su piloto, vehículo, cantidades y <b>monto de flete por camión</b>.
                        El flete cobrado por la vendedora se reparte entre los viajes hasta cuadrar.
                        Venta: <b><?php echo htmlspecialchars($row['code']);?></b> · Tipo: <b><?php echo $tipo_pago;?></b>
                        <?php if ($trips_done > 0): ?>
                        <br><small>Viajes previos registrados: <b><?php echo (int)$trips_done;?></b></small>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="col-sm-12 mb-4">
                <div class="row">
                    <div class="col-md-4">
                        <div class="bg-light-info rounded p-3 text-center">
                            <div class="text-muted font-size-sm">Flete venta (vendedora)</div>
                            <div class="font-weight-bolder font-size-h5" id="lbl_flete_venta"><?php echo $moneda.number_format($flete_venta,2,'.',',');?></div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="bg-light-warning rounded p-3 text-center">
                            <div class="text-muted font-size-sm">Ya asignado a camiones</div>
                            <div class="font-weight-bolder font-size-h5" id="lbl_flete_asignado"><?php echo $moneda.number_format($flete_asignado,2,'.',',');?></div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="bg-light-success rounded p-3 text-center">
                            <div class="text-muted font-size-sm">Restante por asignar</div>
                            <div class="font-weight-bolder font-size-h5 text-success" id="lbl_flete_restante"><?php echo $moneda.number_format($flete_restante,2,'.',',');?></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-sm-4">
                <div class="form-group">
                    <label>Código de venta</label>
                    <input type="text" name="sale_code" class="form-control" value="<?php echo $row['code']; ?>" readonly />
                </div>
            </div>
            <div class="col-sm-4">
                <div class="form-group">
                    <label>Fecha asignada <span class="text-danger">*</span></label>
                    <input type="date" name="shipping_date" class="form-control" value="<?php echo $row['shipping_date']; ?>" required />
                </div>
            </div>
            <div class="col-sm-4">
                <div class="form-group">
                    <label>Fecha de entrega <span class="text-danger">*</span></label>
                    <input type="datetime-local" name="delivery_date" value="<?php echo $actual;?>" required class="form-control" />
                </div>
            </div>
            <div class="col-sm-6">
                <div class="form-group">
                    <label>Estado del viaje <span class="text-danger">*</span></label>
                    <div class="checkbox-inline">
                        <label class="checkbox checkbox-info checkbox-rounded">
                            <input type="radio" value="en_ruta" name="estado" checked>
                            <span></span>En ruta
                        </label>
                        <label class="checkbox checkbox-success checkbox-rounded">
                            <input type="radio" value="entregado" name="estado">
                            <span></span>Entregado
                        </label>
                    </div>
                </div>
            </div>
            <div class="col-sm-6">
                <div class="form-group">
                    <label>Forma de pago <span class="text-danger">*</span></label>
                    <select class="form-control" id="origin" name="origin" onchange="show_accounts(this.value)" required>
                        <option value="0">Efectivo</option>
                        <option value="1">Cheque</option>
                        <option value="2">Tarjeta Débito</option>
                        <option value="3">Transferencia</option>
                    </select>
                    <div class="cuentas mt-2" style="display:none;">
                        <label>Cuenta bancaria <span class="text-danger">*</span></label>
                        <select class="form-control" name="account_bank" id="account_bank">
                            <?php
                            $this->db->order_by('name_account', 'ASC');
                            $this->db->where('status', '1');
                            $this->db->where('bank_id !=', '0');
                            $this->db->group_start();
                            $this->db->where('branch_id', $branch_id);
                            $this->db->or_where('branch_id', 0);
                            $this->db->group_end();
                            $accounts = $this->db->get('account_bank')->result_array();
                            foreach($accounts as $rs):?>
                            <option value="<?php echo $rs['account_bank_id']?>"><?php echo $rs['name_account'].' | '.$this->db->get_where('bank', array('bank_id' => $rs['bank_id']))->row()->name;?></option>
                            <?php endforeach;?>
                        </select>
                    </div>
                </div>
            </div>

            <div class="col-sm-12">
                <h5 class="text-dark mb-3">Productos de la venta</h5>
                <div class="table-responsive mb-4">
                    <table class="table table-bordered table-sm">
                        <thead>
                            <tr>
                                <th>Producto</th>
                                <th class="text-center">Vendido</th>
                                <th class="text-center">Ya enviado</th>
                                <th class="text-center">Restante</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($lines as $ln): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($ln['product_name']);?></td>
                                <td class="text-center"><?php echo rtrim(rtrim(number_format($ln['sold'],2,'.',''), '0'), '.');?></td>
                                <td class="text-center"><?php echo rtrim(rtrim(number_format($ln['delivered'],2,'.',''), '0'), '.');?></td>
                                <td class="text-center"><b class="text-primary remaining-label" data-line="<?php echo (int)$ln['line_index'];?>"><?php echo rtrim(rtrim(number_format($ln['remaining'],2,'.',''), '0'), '.');?></b></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($lines)): ?>
                            <tr><td colspan="4" class="text-center text-muted">Sin productos en la venta</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="col-sm-12">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h5 class="text-dark mb-0">Viajes / entregas parciales</h5>
                    <button type="button" class="btn btn-sm btn-light-primary font-weight-bold" onclick="agregarViaje()">+ Agregar viaje</button>
                </div>
                <div id="viajes_container"></div>
                <small class="text-muted">Ejemplo: un viaje con 40 sacos en camión UD y otro con 20 m de arena en Foton.</small>
            </div>

            <div class="col-sm-12 mt-3">
                <div class="form-group">
                    <label>Dirección <span class="text-danger">*</span></label>
                    <?php $direccion = '';
                    if (!empty($row['client_id'])) {
                        $cli = $this->db->get_where('client', array('client_id'=>$row['client_id']))->row();
                        if ($cli) $direccion = $cli->address;
                    }
                    if ($direccion == '' && !empty($row['delivery'])) $direccion = $row['delivery'];
                    if ($direccion == '' && !empty($row['address'])) $direccion = $row['address'];
                    ?>
                    <textarea name="address" class="form-control" required placeholder="Dirección exacta de entrega"><?php echo htmlspecialchars($direccion);?></textarea>
                </div>
            </div>
            <div class="col-sm-12">
                <div class="form-group">
                    <label>Notas</label>
                    <textarea name="notes" class="form-control" placeholder="Anotaciones sobre la entrega o gastos extra"></textarea>
                </div>
            </div>

            <div class="modal-footer w-100">
                <button type="button" class="btn btn-light-primary font-weight-bold" data-dismiss="modal">Cerrar</button>
                <button type="submit" class="btn btn-primary font-weight-bold" id="success">Guardar viaje(s)</button>
            </div>
        </div>
    </form>
</div>

<script type="text/javascript">
(function() {
    var moneda = <?php echo json_encode($moneda); ?>;
    var shippingCost = <?php echo json_encode((float)$flete_venta); ?>;
    var freightAllocatedPrev = <?php echo json_encode((float)$flete_asignado); ?>;
    var freightRemaining = <?php echo json_encode((float)$flete_restante); ?>;
    var lines = <?php echo json_encode($lines); ?>;
    var employees = <?php echo json_encode(array_map(function($e) {
        return array('id' => $e['admin_id'], 'name' => '');
    }, $employees)); ?>;
    <?php
    $emp_opts = '';
    foreach ($employees as $rs) {
        $sel = ($rs['admin_id'] == $user_id) ? ' selected' : '';
        $emp_opts .= '<option value="'.$rs['admin_id'].'"'.$sel.'>'.htmlspecialchars($this->crud_model->getName('admin', $rs['admin_id']), ENT_QUOTES).'</option>';
    }
    $tr_opts = '';
    foreach ($transports as $tr) {
        $tr_opts .= '<option value="'.$tr['transport_id'].'">'.htmlspecialchars($tr['name'].' - '.$tr['license_plate'], ENT_QUOTES).'</option>';
    }
    $co_opts = '';
    foreach ($companies as $com) {
        $co_opts .= '<option value="'.$com['delivery_company_id'].'">'.htmlspecialchars($com['name'], ENT_QUOTES).'</option>';
    }
    ?>
    var empOptions = <?php echo json_encode($emp_opts); ?>;
    var transportOptions = <?php echo json_encode($tr_opts); ?>;
    var companyOptions = <?php echo json_encode($co_opts); ?>;
    var viajeIndex = 0;

    // Ampliar modal para esta vista
    $('#exampleModal .modal-dialog').addClass('modal-xl');
    $('#exampleModal').on('hidden.bs.modal', function() {
        $('#exampleModal .modal-dialog').removeClass('modal-xl');
    });

    window.show_accounts = function(value) {
        if (value > 0) {
            document.getElementById("account_bank").required = true;
            $('.cuentas').show(300);
        } else {
            document.getElementById("account_bank").required = false;
            $('.cuentas').hide(300);
        }
    };

    function productRowsHtml(idx) {
        var html = '';
        for (var i = 0; i < lines.length; i++) {
            var ln = lines[i];
            var rem = parseFloat(ln.remaining) || 0;
            if (rem <= 0) continue;
            html += '<tr>' +
                '<td>' + $('<div/>').text(ln.product_name).html() + '</td>' +
                '<td class="text-center">' + rem + '</td>' +
                '<td><input type="number" class="form-control form-control-sm qty-input" min="0" step="any" max="' + rem + '" ' +
                'name="trips[' + idx + '][qty][' + ln.line_index + ']" value="0" data-line="' + ln.line_index + '" data-max="' + rem + '" oninput="recalcularRestantes()" /></td>' +
                '</tr>';
        }
        if (!html) {
            html = '<tr><td colspan="3" class="text-muted text-center">No hay cantidades pendientes</td></tr>';
        }
        return html;
    }

    function fleteUsadoEnFormulario() {
        var sum = 0;
        $('.viaje-block .cost-input').each(function() {
            sum += parseFloat($(this).val()) || 0;
        });
        return sum;
    }

    function actualizarResumenFlete() {
        var usado = fleteUsadoEnFormulario();
        var asignado = freightAllocatedPrev + usado;
        var restante = Math.max(0, shippingCost - asignado);
        $('#lbl_flete_asignado').text(moneda + asignado.toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ','));
        $('#lbl_flete_restante').text(moneda + restante.toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ','));
        return restante;
    }

    window.agregarViaje = function() {
        var idx = viajeIndex++;
        var usado = fleteUsadoEnFormulario();
        var costDefault = Math.max(0, freightRemaining - usado);
        var html =
            '<div class="card card-custom border mb-4 viaje-block" data-idx="' + idx + '">' +
            '  <div class="card-header py-3 d-flex justify-content-between align-items-center">' +
            '    <span class="font-weight-bolder">Viaje #' + (idx + 1) + '</span>' +
            '    <button type="button" class="btn btn-sm btn-light-danger" onclick="quitarViaje(this)">Quitar</button>' +
            '  </div>' +
            '  <div class="card-body py-4">' +
            '    <div class="row">' +
            '      <div class="col-md-6">' +
            '        <div class="form-group"><label>Piloto / responsable <span class="text-danger">*</span></label>' +
            '        <select class="form-control" name="trips[' + idx + '][responsable]" required><option value="">Seleccionar</option>' + empOptions + '</select></div>' +
            '      </div>' +
            '      <div class="col-md-6">' +
            '        <div class="form-group"><label>Vehículo / transporte <span class="text-danger">*</span></label>' +
            '        <select class="form-control transporte-select" name="trips[' + idx + '][transporte]" required onchange="toggleTransporteViaje(this)">' +
            '          <option value="">Seleccionar</option>' +
            '          <optgroup label="Externo"><option value="externo">Servicio externo</option></optgroup>' +
            '          <optgroup label="Interno"><option value="new_interno">Nuevo transporte</option>' + transportOptions + '</optgroup>' +
            '        </select></div>' +
            '        <div class="input-group mb-2 new-transport-wrap" style="display:none;">' +
            '          <input class="form-control" type="text" name="trips[' + idx + '][transport_name]" placeholder="Nombre vehículo" />' +
            '          <input class="form-control" type="text" name="trips[' + idx + '][transport_plate]" placeholder="Placa" />' +
            '        </div>' +
            '        <div class="input-group mb-2 externo-wrap" style="display:none;">' +
            '          <input class="form-control" type="text" name="trips[' + idx + '][delivery_code]" placeholder="Código guía" />' +
            '          <select class="form-control" name="trips[' + idx + '][list_company]">' + companyOptions + '</select>' +
            '        </div>' +
            '      </div>' +
            '      <div class="col-md-4"><div class="form-group"><label>Monto flete (camión)</label>' +
            '        <input type="number" class="form-control cost-input" name="trips[' + idx + '][cost]" value="' + costDefault.toFixed(2) + '" min="0" step="0.01" oninput="calcTotalViaje(this)" />' +
            '        <small class="text-muted">Parte del flete de la venta para este camión</small></div></div>' +
            '      <div class="col-md-4"><div class="form-group"><label>Costo extra</label>' +
            '        <input type="number" class="form-control cost-extra-input" name="trips[' + idx + '][cost_extra]" value="0" min="0" step="0.01" oninput="calcTotalViaje(this)" />' +
            '        <small class="text-muted">Fuera del flete de venta</small></div></div>' +
            '      <div class="col-md-4"><div class="form-group"><label>Total viaje</label>' +
            '        <input type="number" class="form-control total-input" name="trips[' + idx + '][total]" value="' + costDefault.toFixed(2) + '" min="0" step="0.01" readonly /></div></div>' +
            '      <div class="col-12">' +
            '        <label>Cantidades de este viaje</label>' +
            '        <div class="table-responsive"><table class="table table-sm table-bordered mb-0">' +
            '          <thead><tr><th>Producto</th><th class="text-center">Disponible</th><th>Cantidad</th></tr></thead>' +
            '          <tbody>' + productRowsHtml(idx) + '</tbody>' +
            '        </table></div>' +
            '      </div>' +
            '    </div>' +
            '  </div>' +
            '</div>';
        $('#viajes_container').append(html);
        renumerarViajes();
        actualizarResumenFlete();
    };

    window.quitarViaje = function(btn) {
        if ($('.viaje-block').length <= 1) {
            alert('Debe quedar al menos un viaje.');
            return;
        }
        $(btn).closest('.viaje-block').remove();
        renumerarViajes();
        recalcularRestantes();
        actualizarResumenFlete();
    };

    function renumerarViajes() {
        $('.viaje-block').each(function(i) {
            $(this).find('.card-header .font-weight-bolder').text('Viaje #' + (i + 1));
        });
    }

    window.toggleTransporteViaje = function(sel) {
        var block = $(sel).closest('.viaje-block');
        var val = $(sel).val();
        block.find('.new-transport-wrap').hide();
        block.find('.externo-wrap').hide();
        if (val === 'new_interno') block.find('.new-transport-wrap').show();
        if (val === 'externo') block.find('.externo-wrap').show();
    };

    window.calcTotalViaje = function(el) {
        var block = $(el).closest('.viaje-block');
        var c = parseFloat(block.find('.cost-input').val()) || 0;
        var e = parseFloat(block.find('.cost-extra-input').val()) || 0;
        block.find('.total-input').val((c + e).toFixed(2));
        actualizarResumenFlete();
    };

    window.recalcularRestantes = function() {
        var used = {};
        $('.qty-input').each(function() {
            var line = $(this).data('line');
            var v = parseFloat($(this).val()) || 0;
            used[line] = (used[line] || 0) + v;
        });
        for (var i = 0; i < lines.length; i++) {
            var ln = lines[i];
            var rem = Math.max(0, (parseFloat(ln.remaining) || 0) - (used[ln.line_index] || 0));
            $('.remaining-label[data-line="' + ln.line_index + '"]').text(rem);
        }
    };

    window.validarEntregaParcial = function() {
        var used = {};
        var anyQty = false;
        var ok = true;
        $('.viaje-block').each(function() {
            var block = $(this);
            if (!block.find('select[name*="[responsable]"]').val() || !block.find('.transporte-select').val()) {
                ok = false;
            }
            block.find('.qty-input').each(function() {
                var line = $(this).data('line');
                var max = parseFloat($(this).data('max')) || 0;
                var v = parseFloat($(this).val()) || 0;
                if (v < 0) ok = false;
                used[line] = (used[line] || 0) + v;
                if (v > 0) anyQty = true;
            });
        });
        if (!ok) {
            alert('Completa piloto y vehículo en cada viaje.');
            return false;
        }
        if (!anyQty) {
            alert('Indica al menos una cantidad de producto en algún viaje.');
            return false;
        }
        for (var i = 0; i < lines.length; i++) {
            var ln = lines[i];
            var rem = parseFloat(ln.remaining) || 0;
            if ((used[ln.line_index] || 0) > rem + 0.0001) {
                alert('Las cantidades del producto "' + ln.product_name + '" superan el restante (' + rem + ').');
                return false;
            }
        }
        if (shippingCost > 0) {
            var fleteForm = fleteUsadoEnFormulario();
            if (fleteForm > freightRemaining + 0.009) {
                alert('El flete de los viajes (' + fleteForm.toFixed(2) + ') supera el restante (' + freightRemaining.toFixed(2) + ' de ' + shippingCost.toFixed(2) + ').');
                return false;
            }
        }
        return true;
    };

    // Primer viaje por defecto
    agregarViaje();
})();
</script>
<?php endforeach; ?>
