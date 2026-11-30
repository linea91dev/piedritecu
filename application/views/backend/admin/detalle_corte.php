<?php
$moneda = $this->crud_model->get_info("moneda");
$corte = $detalle['corte'];
$totales = $detalle['totales'];
setlocale(LC_TIME, "spanish");

if (!function_exists('corte_estado_label')) {
    function corte_estado_label($estado) {
        $map = array(
            1 => array('Crédito', 'warning'),
            2 => array('Completada', 'success'),
            3 => array('Anulada', 'danger'),
            4 => array('Cambio', 'info'),
            5 => array('Aplicado', 'primary'),
            6 => array('Error FEL', 'danger')
        );
        return isset($map[$estado]) ? $map[$estado] : array('N/A', 'secondary');
    }
}

$tabs_ventas = array(
    array('id' => 'tab-ventas', 'key' => 'ventas', 'total' => 'ventas', 'active' => true),
    array('id' => 'tab-fel', 'key' => 'ventas_fel', 'total' => 'fel', 'active' => false),
    array('id' => 'tab-sin-fel', 'key' => 'ventas_sin_fel', 'total' => 'sin_fel', 'active' => false),
    array('id' => 'tab-anuladas', 'key' => 'ventas_anuladas', 'total' => 'anuladas', 'active' => false),
    array('id' => 'tab-cobradas', 'key' => 'ventas_cobradas', 'total' => 'cobradas', 'active' => false),
);
?>
<div class="container-fluid">
    <div class="row">
        <div class="col-xl-12">
            <div class="card card-custom">
                <div class="card-header flex-wrap border-0 pt-6 pb-0">
                    <div class="card-title">
                        <h3 class="card-label">Detalle de corte de caja</h3>
                    </div>
                    <div class="card-toolbar">
                        <a href="<?php echo base_url();?>admin/historial_cortes/"
                            class="btn btn-light-primary font-weight-bolder">
                            Regresar
                        </a>
                    </div>
                </div>
                <div class="card-body">
                    <div class="row mb-8">
                        <div class="col-md-3">
                            <div class="bg-light-primary rounded p-5 mb-3">
                                <span class="text-muted d-block">Cajero</span>
                                <span class="font-weight-bold font-size-h6">
                                    <?php echo $this->crud_model->getName('admin', $corte->user_id);?>
                                </span>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="bg-light-info rounded p-5 mb-3">
                                <span class="text-muted d-block">Sucursal</span>
                                <span class="font-weight-bold font-size-h6">
                                    <?php echo $this->db->get_where('branch', array('branch_id' => $corte->branch_id))->row()->name;?>
                                </span>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="bg-light-warning rounded p-5 mb-3">
                                <span class="text-muted d-block">Cierre</span>
                                <span class="font-weight-bold font-size-h6">
                                    <?php echo date('d/m/Y h:i A', strtotime($corte->date_close.' '.$corte->time_close));?>
                                </span>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="bg-light-success rounded p-5 mb-3">
                                <span class="text-muted d-block">Periodo</span>
                                <span class="font-weight-bold">
                                    <?php echo date('d/m/Y H:i', strtotime($detalle['from']));?>
                                    —
                                    <?php echo date('d/m/Y H:i', strtotime($detalle['to']));?>
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="row mb-8">
                        <div class="col-md-3">
                            <span class="text-muted">Monto inicial</span>
                            <div class="font-weight-bolder font-size-h5"><?php echo $moneda.number_format($corte->amount_initial, 2);?></div>
                        </div>
                        <div class="col-md-3">
                            <span class="text-muted">Monto final</span>
                            <div class="font-weight-bolder font-size-h5"><?php echo $moneda.number_format($corte->amount_final, 2);?></div>
                        </div>
                        <div class="col-md-3">
                            <span class="text-muted">Diferencia</span>
                            <div class="font-weight-bolder font-size-h5"><?php echo $moneda.number_format($corte->difference_cash, 2);?></div>
                        </div>
                        <div class="col-md-3">
                            <span class="text-muted">Notas</span>
                            <div><?php echo $corte->notes != '' ? html_escape($corte->notes) : '—';?></div>
                        </div>
                    </div>

                    <ul class="nav nav-tabs nav-tabs-line mb-5" role="tablist">
                        <li class="nav-item">
                            <a class="nav-link active" data-toggle="tab" href="#tab-ventas">Ventas (<?php echo count($detalle['ventas']);?>)</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" data-toggle="tab" href="#tab-fel">Con FEL (<?php echo count($detalle['ventas_fel']);?>)</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" data-toggle="tab" href="#tab-sin-fel">Sin FEL (<?php echo count($detalle['ventas_sin_fel']);?>)</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" data-toggle="tab" href="#tab-anuladas">Anuladas (<?php echo count($detalle['ventas_anuladas']);?>)</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" data-toggle="tab" href="#tab-cobros">Cobros crédito (<?php echo count($detalle['cobros_credito']);?>)</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" data-toggle="tab" href="#tab-cobradas">Cobradas (<?php echo count($detalle['ventas_cobradas']);?>)</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" data-toggle="tab" href="#tab-gastos">Gastos (<?php echo count($detalle['gastos']);?>)</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" data-toggle="tab" href="#tab-compras">Compras (<?php echo count($detalle['compras']);?>)</a>
                        </li>
                    </ul>

                    <div class="tab-content">
                        <?php foreach ($tabs_ventas as $tab):
                            $rows = $detalle[$tab['key']];
                            $total_key = $tab['total'];
                        ?>
                        <div class="tab-pane fade <?php echo $tab['active'] ? 'show active' : '';?>" id="<?php echo $tab['id'];?>" role="tabpanel">
                            <?php if (empty($rows)): ?>
                                <div class="text-muted py-8 text-center">Sin registros en este periodo.</div>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-head-custom table-vertical-center">
                                        <thead>
                                            <tr>
                                                <th>Código</th>
                                                <th>Fecha</th>
                                                <th>Cliente</th>
                                                <th>Estado</th>
                                                <th>FEL</th>
                                                <th class="text-right">Total</th>
                                                <th class="text-right">Comprobante</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                        <?php foreach ($rows as $v):
                                            list($est_txt, $est_cls) = corte_estado_label((int)$v['estado']);
                                            $fel = isset($v['FEL']) ? (int)$v['FEL'] : 0;
                                        ?>
                                            <tr>
                                                <td>
                                                    <a href="<?php echo base_url();?>admin/detalles_venta/<?php echo $v['code'];?>">
                                                        <?php echo $v['code'];?>
                                                    </a>
                                                </td>
                                                <td><?php echo date('d/m/Y', strtotime($v['date'])).' '.(!empty($v['time']) ? date('h:i A', strtotime($v['time'])) : '');?></td>
                                                <td><?php echo html_escape($v['name']);?></td>
                                                <td><span class="label label-light-<?php echo $est_cls;?> label-inline"><?php echo $est_txt;?></span></td>
                                                <td>
                                                    <?php if ($fel === 1): ?>
                                                        <span class="label label-light-success label-inline" style="color:#000 !important;">Sí</span>
                                                    <?php else: ?>
                                                        <span class="label label-light-secondary label-inline" style="color:#000 !important;">No</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-right"><?php echo $moneda.number_format($v['total'], 2);?></td>
                                                <td class="text-right">
                                                    <a href="<?php echo base_url();?>admin/export_pdf/voucher_sale/<?php echo $v['code'];?>"
                                                       target="_blank" class="btn btn-sm btn-light-primary" title="Comprobante">
                                                        <i class="la la-file-pdf-o"></i>
                                                    </a>
                                                    <?php if ($fel === 1): ?>
                                                    <a href="<?php echo base_url();?>admin/export_pdf/ventaFEL/<?php echo $v['code'];?>"
                                                       target="_blank" class="btn btn-sm btn-light-success" title="FEL">
                                                        FEL
                                                    </a>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                        </tbody>
                                        <tfoot>
                                            <tr>
                                                <th colspan="5" class="text-right">Total</th>
                                                <th class="text-right"><?php echo $moneda.number_format($totales[$total_key], 2);?></th>
                                                <th></th>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>

                        <div class="tab-pane fade" id="tab-cobros" role="tabpanel">
                            <?php if (empty($detalle['cobros_credito'])): ?>
                                <div class="text-muted py-8 text-center">Sin cobros de crédito en este periodo.</div>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-head-custom table-vertical-center">
                                        <thead>
                                            <tr>
                                                <th>Fecha</th>
                                                <th>Venta</th>
                                                <th>Cliente</th>
                                                <th>Método</th>
                                                <th class="text-right">Monto</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                        <?php foreach ($detalle['cobros_credito'] as $c): ?>
                                            <tr>
                                                <td><?php echo date('d/m/Y h:i A', strtotime($c['datetime']));?></td>
                                                <td>
                                                    <a href="<?php echo base_url();?>admin/detalles_venta/<?php echo $c['sale_code'];?>">
                                                        <?php echo $c['sale_code'];?>
                                                    </a>
                                                </td>
                                                <td><?php echo html_escape($c['client_name']);?></td>
                                                <td><?php echo html_escape(isset($c['method']) ? $c['method'] : '—');?></td>
                                                <td class="text-right"><?php echo $moneda.number_format($c['amount'], 2);?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                        </tbody>
                                        <tfoot>
                                            <tr>
                                                <th colspan="4" class="text-right">Total cobros</th>
                                                <th class="text-right"><?php echo $moneda.number_format($totales['cobros'], 2);?></th>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="tab-pane fade" id="tab-gastos" role="tabpanel">
                            <?php if (empty($detalle['gastos'])): ?>
                                <div class="text-muted py-8 text-center">Sin gastos en este periodo.</div>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-head-custom table-vertical-center">
                                        <thead>
                                            <tr>
                                                <th>Fecha</th>
                                                <th>Concepto</th>
                                                <th>Método</th>
                                                <th class="text-right">Monto</th>
                                                <th></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                        <?php foreach ($detalle['gastos'] as $g): ?>
                                            <tr>
                                                <td><?php
                                                    $gd = !empty($g['datetime']) ? $g['datetime'] : $g['date'];
                                                    echo date('d/m/Y H:i', strtotime($gd));
                                                ?></td>
                                                <td><?php
                                                    if (!empty($g['details'])) echo html_escape($g['details']);
                                                    elseif (!empty($g['description'])) echo html_escape($g['description']);
                                                    elseif (!empty($g['provider'])) echo html_escape($g['provider']);
                                                    else echo '—';
                                                ?></td>
                                                <td><?php
                                                    if (isset($g['origin']) && (int)$g['origin'] > 0) echo 'Banco/Cuenta';
                                                    else echo 'Efectivo';
                                                ?></td>
                                                <td class="text-right"><?php echo $moneda.number_format($g['amount'], 2);?></td>
                                                <td class="text-right">
                                                    <a href="<?php echo base_url();?>admin/detalles_egreso/<?php echo $g['expense_id'];?>"
                                                       class="btn btn-sm btn-light-primary">Ver</a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                        </tbody>
                                        <tfoot>
                                            <tr>
                                                <th colspan="3" class="text-right">Total gastos</th>
                                                <th class="text-right"><?php echo $moneda.number_format($totales['gastos'], 2);?></th>
                                                <th></th>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="tab-pane fade" id="tab-compras" role="tabpanel">
                            <?php if (empty($detalle['compras'])): ?>
                                <div class="text-muted py-8 text-center">Sin compras en este periodo.</div>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-head-custom table-vertical-center">
                                        <thead>
                                            <tr>
                                                <th>Código</th>
                                                <th>Fecha</th>
                                                <th>Proveedor</th>
                                                <th class="text-right">Total</th>
                                                <th></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                        <?php foreach ($detalle['compras'] as $p): ?>
                                            <tr>
                                                <td><?php echo $p['code'];?></td>
                                                <td><?php echo date('d/m/Y', strtotime($p['date']));?></td>
                                                <td><?php
                                                    if (!empty($p['provider'])) {
                                                        echo html_escape($this->crud_model->getSingleName('provider', $p['provider']));
                                                    } else {
                                                        echo '—';
                                                    }
                                                ?></td>
                                                <td class="text-right"><?php echo $moneda.number_format($p['total'], 2);?></td>
                                                <td class="text-right">
                                                    <a href="<?php echo base_url();?>admin/detalles_compra/<?php echo $p['code'];?>"
                                                       class="btn btn-sm btn-light-primary">Ver</a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                        </tbody>
                                        <tfoot>
                                            <tr>
                                                <th colspan="3" class="text-right">Total compras</th>
                                                <th class="text-right"><?php echo $moneda.number_format($totales['compras'], 2);?></th>
                                                <th></th>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
