<?php
    $moneda = $this->crud_model->get_info('moneda');
    $rows = isset($cierre['rows']) ? $cierre['rows'] : array();
    $por_camion = isset($cierre['por_camion']) ? $cierre['por_camion'] : array();
    $totales = isset($cierre['totales']) ? $cierre['totales'] : array('viajes'=>0,'flete'=>0,'extra'=>0,'total'=>0);
    if (!isset($periodo)) $periodo = 'diario';
    if (!isset($month)) $month = date('m');
    if (!isset($year)) $year = date('Y');
?>
<div class="container-fluid">
    <div class="row">
        <div class="col-xl-12">
            <div class="card card-custom">
                <div class="card-header flex-wrap border-0 pt-6 pb-0">
                    <div class="card-title">
                        <h3 class="card-label">Cierre de entregas
                            <span class="d-block text-muted pt-2 font-size-sm">
                                Factura (crédito/contado), camión y flete asignado por viaje. Diario o mensual.
                            </span>
                        </h3>
                    </div>
                    <div class="card-toolbar">
                        <?php if (!empty($rows) && ($user_type == 1 || $permisos['reportes_envios'] == 1)): ?>
                        <div class="dropdown dropdown-inline mr-2">
                            <button type="button" class="btn btn-light-primary font-weight-bolder dropdown-toggle" data-toggle="dropdown">
                                Exportar
                            </button>
                            <div class="dropdown-menu dropdown-menu-sm dropdown-menu-right">
                                <ul class="navi flex-column navi-hover py-2">
                                    <li class="navi-item">
                                        <a class="navi-link" href="<?php echo base_url();?>admin/export_excel/cierre_entregas/<?php echo $date_initial;?>/<?php echo $date_final;?>">
                                            <span class="navi-icon"><i class="la la-file-excel-o"></i></span>
                                            <span class="navi-text">Excel</span>
                                        </a>
                                    </li>
                                    <li class="navi-item">
                                        <a class="navi-link" target="_blank" href="<?php echo base_url();?>admin/export_pdf/cierre_entregas/<?php echo $date_initial;?>/<?php echo $date_final;?>">
                                            <span class="navi-icon"><i class="la la-file-pdf-o"></i></span>
                                            <span class="navi-text">PDF</span>
                                        </a>
                                    </li>
                                </ul>
                            </div>
                        </div>
                        <?php endif; ?>
                        <a href="<?php echo base_url();?>admin/entregas/" class="btn btn-light-success font-weight-bolder">Entregas</a>
                        <a href="<?php echo base_url();?>admin/envios/" class="btn btn-light-primary font-weight-bolder ml-2">Envíos</a>
                    </div>
                </div>
                <div class="card-body">
                    <form method="post" action="<?php echo base_url();?>admin/cierre_entregas/" class="mb-8">
                        <div class="row align-items-end">
                            <div class="col-md-2">
                                <label>Periodo</label>
                                <select name="periodo" id="periodo_cierre" class="form-control" onchange="togglePeriodoCierre()">
                                    <option value="diario" <?php if($periodo=='diario') echo 'selected';?>>Diario / rango</option>
                                    <option value="mensual" <?php if($periodo=='mensual') echo 'selected';?>>Mensual</option>
                                </select>
                            </div>
                            <div class="col-md-2 filtro-diario">
                                <label>Desde</label>
                                <input type="date" name="date_initial" class="form-control" value="<?php echo htmlspecialchars($date_initial);?>" />
                            </div>
                            <div class="col-md-2 filtro-diario">
                                <label>Hasta</label>
                                <input type="date" name="date_final" class="form-control" value="<?php echo htmlspecialchars($date_final);?>" />
                            </div>
                            <div class="col-md-2 filtro-mensual" style="display:none;">
                                <label>Mes</label>
                                <select name="month" class="form-control">
                                    <?php for ($m=1;$m<=12;$m++): $mm=str_pad($m,2,'0',STR_PAD_LEFT); ?>
                                    <option value="<?php echo $mm;?>" <?php if($month==$mm) echo 'selected';?>><?php echo $mm;?></option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            <div class="col-md-2 filtro-mensual" style="display:none;">
                                <label>Año</label>
                                <input type="number" name="year" class="form-control" value="<?php echo (int)$year;?>" min="2020" max="2100" />
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-success font-weight-bolder">Buscar</button>
                            </div>
                        </div>
                    </form>

                    <div class="row mb-6">
                        <div class="col-md-3">
                            <div class="bg-light rounded p-4 text-center">
                                <div class="text-muted">Viajes</div>
                                <div class="font-weight-bolder font-size-h4"><?php echo (int)$totales['viajes'];?></div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="bg-light-primary rounded p-4 text-center">
                                <div class="text-muted">Flete asignado</div>
                                <div class="font-weight-bolder font-size-h4"><?php echo $moneda.number_format($totales['flete'],2,'.',',');?></div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="bg-light-warning rounded p-4 text-center">
                                <div class="text-muted">Costo extra</div>
                                <div class="font-weight-bolder font-size-h4"><?php echo $moneda.number_format($totales['extra'],2,'.',',');?></div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="bg-light-success rounded p-4 text-center">
                                <div class="text-muted">Total distribución</div>
                                <div class="font-weight-bolder font-size-h4"><?php echo $moneda.number_format($totales['total'],2,'.',',');?></div>
                            </div>
                        </div>
                    </div>

                    <h5 class="mb-3">Acumulado por camión</h5>
                    <div class="table-responsive mb-8">
                        <table class="table table-bordered table-sm">
                            <thead>
                                <tr>
                                    <th>Camión / transporte</th>
                                    <th class="text-center">Viajes</th>
                                    <th class="text-right">Flete</th>
                                    <th class="text-right">Extra</th>
                                    <th class="text-right">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php if (empty($por_camion)): ?>
                                <tr><td colspan="5" class="text-center text-muted">Sin datos en el periodo</td></tr>
                            <?php else: foreach ($por_camion as $c): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($c['camion']);?></td>
                                    <td class="text-center"><?php echo (int)$c['viajes'];?></td>
                                    <td class="text-right"><?php echo $moneda.number_format($c['flete'],2,'.',',');?></td>
                                    <td class="text-right"><?php echo $moneda.number_format($c['extra'],2,'.',',');?></td>
                                    <td class="text-right"><b><?php echo $moneda.number_format($c['total'],2,'.',',');?></b></td>
                                </tr>
                            <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <h5 class="mb-3">Detalle de viajes
                        <small class="text-muted">(<?php echo date('d/m/Y', strtotime($date_initial));?> — <?php echo date('d/m/Y', strtotime($date_final));?>)</small>
                    </h5>
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover table-sm" id="tabla_cierre_entregas">
                            <thead>
                                <tr>
                                    <th>Fecha</th>
                                    <th>Factura / venta</th>
                                    <th>Tipo</th>
                                    <th>Cliente</th>
                                    <th>Camión</th>
                                    <th>Piloto</th>
                                    <th>Productos</th>
                                    <th class="text-right">Flete viaje</th>
                                    <th class="text-right">Flete venta</th>
                                    <th class="text-right">Asignado venta</th>
                                    <th>Estado</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php if (empty($rows)): ?>
                                <tr><td colspan="11" class="text-center text-muted">Sin entregas en el periodo seleccionado</td></tr>
                            <?php else: foreach ($rows as $r): ?>
                                <tr>
                                    <td><?php echo date('d/m/Y H:i', strtotime($r['fecha']));?></td>
                                    <td>
                                        <b><?php echo htmlspecialchars($r['factura']);?></b>
                                        <br><small class="text-muted"><?php echo htmlspecialchars($r['sale_code']);?></small>
                                    </td>
                                    <td>
                                        <?php if ($r['credito']): ?>
                                        <span class="label label-light-warning label-inline">Crédito</span>
                                        <?php else: ?>
                                        <span class="label label-light-success label-inline">Contado</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($r['cliente']);?></td>
                                    <td><?php echo htmlspecialchars($r['camion']);?></td>
                                    <td><?php echo htmlspecialchars($r['piloto']);?></td>
                                    <td><small><?php echo htmlspecialchars($r['productos']);?></small></td>
                                    <td class="text-right"><?php echo $moneda.number_format($r['flete_viaje'],2,'.',',');?></td>
                                    <td class="text-right"><?php echo $moneda.number_format($r['flete_venta'],2,'.',',');?></td>
                                    <td class="text-right">
                                        <?php
                                            $ok = abs($r['flete_asignado_venta'] - $r['flete_venta']) < 0.02;
                                            echo $moneda.number_format($r['flete_asignado_venta'],2,'.',',');
                                            if ($r['flete_venta'] > 0) {
                                                echo $ok
                                                    ? ' <span class="text-success">✓</span>'
                                                    : ' <span class="text-warning">pend.</span>';
                                            }
                                        ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($r['estado_viaje']);?></td>
                                </tr>
                            <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<script type="text/javascript">
function togglePeriodoCierre() {
    var p = document.getElementById('periodo_cierre').value;
    if (p === 'mensual') {
        $('.filtro-diario').hide();
        $('.filtro-mensual').show();
    } else {
        $('.filtro-diario').show();
        $('.filtro-mensual').hide();
    }
}
$(function(){ togglePeriodoCierre(); });
</script>
