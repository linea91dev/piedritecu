<?php
$provider = $this->db->get_where('provider', array('provider_id' => $provider_id))->row();
$data = $this->crud_model->get_credits_provider($provider_id);
$moneda = $this->crud_model->get_info("moneda");
$this->crud_model->ensure_shopping_credit_days_columns();
$creditos_rows = $data->result_array();
$resumen = array(
    30 => array('label' => '1-30 días', 'count' => 0, 'total' => 0, 'pendiente' => 0),
    60 => array('label' => '31-60 días', 'count' => 0, 'total' => 0, 'pendiente' => 0),
    90 => array('label' => '61-90 días', 'count' => 0, 'total' => 0, 'pendiente' => 0),
    91 => array('label' => 'Más de 91 días', 'count' => 0, 'total' => 0, 'pendiente' => 0),
    0 => array('label' => 'Sin plazo', 'count' => 0, 'total' => 0, 'pendiente' => 0),
);
$activos = 0;
$vencidos = 0;
$hoy = date('Y-m-d');
foreach ($creditos_rows as $cr) {
    $dias = $this->crud_model->bucket_credit_dias(isset($cr['dias_credito']) ? $cr['dias_credito'] : 0);
    $pend = max(0, floatval($cr['total']) - floatval($cr['total_pagado']));
    $resumen[$dias]['count']++;
    $resumen[$dias]['total'] += floatval($cr['total']);
    $resumen[$dias]['pendiente'] += $pend;
    if ((int)$cr['credito'] === 1 && $pend > 0) {
        $activos++;
        $due = !empty($cr['date_due']) ? $cr['date_due'] : $this->crud_model->calculate_sale_date_due($cr['date'], isset($cr['dias_credito']) ? $cr['dias_credito'] : 0);
        if ($due && $due < $hoy) $vencidos++;
    }
}
$prov_name = $provider ? $provider->name : 'Proveedor';
?>
<div class="container-fluid">
    <div class="row">
        <div class="col-xl-12">
            <div class="card card-custom">
                <div class="card-header flex-wrap border-0 pt-6 pb-0">
                    <div class="card-title">
                        <h3 class="card-label">Créditos con proveedor
                            <span class="d-block text-muted pt-2 font-size-sm"><?php echo htmlspecialchars($prov_name);?> — historial y plazos de vencimiento.</span>
                        </h3>
                    </div>
                    <div class="card-toolbar">
                        <?php if(count($creditos_rows) > 0):?>
                        <div class="dropdown dropdown-inline mr-2">
                            <button type="button" class="btn btn-light-primary font-weight-bolder dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                <span class="svg-icon svg-icon-md">
                                    <svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="24px" height="24px" viewBox="0 0 24 24" version="1.1">
                                        <g stroke="none" stroke-width="1" fill="none" fill-rule="evenodd">
                                            <rect x="0" y="0" width="24" height="24" />
                                            <path d="M3,16 L5,16 C5.55228475,16 6,15.5522847 6,15 C6,14.4477153 5.55228475,14 5,14 L3,14 L3,12 L5,12 C5.55228475,12 6,11.5522847 6,11 C6,10.4477153 5.55228475,10 5,10 L3,10 L3,8 L5,8 C5.55228475,8 6,7.55228475 6,7 C6,6.44771525 5.55228475,6 5,6 L3,6 L3,4 C3,3.44771525 3.44771525,3 4,3 L10,3 C10.5522847,3 11,3.44771525 11,4 L11,19 C11,19.5522847 10.5522847,20 10,20 L4,20 C3.44771525,20 3,19.5522847 3,19 L3,16 Z"
                                                  fill="#000000" opacity="0.3" />
                                            <path d="M16,3 L19,3 C20.1045695,3 21,3.8954305 21,5 L21,15.2485298 C21,15.7329761 20.8241635,16.200956 20.5051534,16.565539 L17.8762883,19.5699562 C17.6944473,19.7777745 17.378566,19.7988332 17.1707477,19.6169922 C17.1540423,19.602375 17.1383289,19.5866616 17.1237117,19.5699562 L14.4948466,16.565539 C14.1758365,16.200956 14,15.7329761 14,15.2485298 L14,5 C14,3.8954305 14.8954305,3 16,3 Z"
                                                  fill="#000000" />
                                        </g>
                                    </svg>
                                </span>Exportar
                            </button>
                            <div class="dropdown-menu dropdown-menu-sm dropdown-menu-right">
                                <ul class="navi flex-column navi-hover py-2">
                                    <li class="navi-header font-weight-bolder text-uppercase font-size-sm text-primary pb-2">
                                        Exportar como:</li>
                                    <li class="navi-item">
                                        <a href="<?php echo base_url().'admin/export_excel/estado_cuenta_credito_proveedor/'.$provider_id;?>" class="navi-link" target="_blank">
                                            <span class="navi-icon">
                                                <i class="la la-file-excel-o"></i>
                                            </span>
                                            <span class="navi-text">Excel</span>
                                        </a>
                                    </li>
                                    <li class="navi-item">
                                        <a href="<?php echo base_url().'admin/export_pdf/estado_cuenta_credito_proveedor/'.$provider_id;?>" class="navi-link" target="_blank">
                                            <span class="navi-icon">
                                                <i class="la la-file-pdf-o"></i>
                                            </span>
                                            <span class="navi-text">PDF</span>
                                        </a>
                                    </li>
                                </ul>
                            </div>
                        </div>
                        <?php endif;?>
                        <a href="<?php echo base_url().'admin/proveedores/';?>"
                            class="btn btn-light-primary font-weight-bolder">
                            <span class="svg-icon svg-icon-md">
                                <svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"
                                    width="24px" height="24px" viewBox="0 0 24 24" version="1.1">
                                    <g stroke="none" stroke-width="1" fill="none" fill-rule="evenodd">
                                        <rect x="0" y="0" width="24" height="24" />
                                        <circle fill="#000000" cx="9" cy="15" r="6" />
                                        <path
                                            d="M8.8012943,7.00241953 C9.83837775,5.20768121 11.7781543,4 14,4 C17.3137085,4 20,6.6862915 20,10 C20,12.2218457 18.7923188,14.1616223 16.9975805,15.1987057 C16.9991904,15.1326658 17,15.0664274 17,15 C17,10.581722 13.418278,7 9,7 C8.93357256,7 8.86733422,7.00080962 8.8012943,7.00241953 Z"
                                            fill="#000000" opacity="0.3" />
                                    </g>
                                </svg>
                            </span> Regresar a proveedores
                        </a>
                    </div>
                </div>
                <div class="card-body">
                    <?php if(count($creditos_rows) > 0):?>

                    <div class="row mb-6">
                        <div class="col-md-3 mb-3">
                            <div class="bg-light-primary rounded p-4">
                                <div class="text-muted">Créditos</div>
                                <div class="font-weight-bolder font-size-h4"><?php echo count($creditos_rows);?></div>
                                <small><?php echo $activos;?> activos · <?php echo $vencidos;?> vencidos</small>
                            </div>
                        </div>
                        <?php foreach (array(30,60,90,91) as $k): ?>
                        <div class="col-md-2 mb-3">
                            <div class="bg-light rounded p-4 border">
                                <div class="text-muted"><?php echo $resumen[$k]['label'];?></div>
                                <div class="font-weight-bolder"><?php echo (int)$resumen[$k]['count'];?></div>
                                <small>Pend.: <?php echo $moneda.number_format($resumen[$k]['pendiente'],2,'.',',');?></small>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-bordered dataTable no-footer dtr-inline" id="kt_datatable">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Código</th>
                                    <th>Fecha</th>
                                    <th>Estado</th>
                                    <th>Plazo</th>
                                    <th>Vencimiento</th>
                                    <th>Responsable</th>
                                    <th>Total</th>
                                    <th>Pendiente</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody id='table'>
                                <?php $n=1; foreach($creditos_rows as $row):
                                    $dias_raw = isset($row['dias_credito']) ? (int)$row['dias_credito'] : 0;
                                    $plazo = $this->crud_model->get_sale_credit_plazo_label($dias_raw);
                                    $due = !empty($row['date_due']) ? $row['date_due'] : $this->crud_model->calculate_sale_date_due($row['date'], $dias_raw);
                                    $pend = max(0, floatval($row['total']) - floatval($row['total_pagado']));
                                    $is_overdue = ((int)$row['credito'] === 1 && $pend > 0 && !empty($due) && $due < $hoy);
                                ?>
                                <tr>
                                    <td><?php echo $n++; ?></td>
                                    <td><b><?php echo htmlspecialchars($row['code']);?></b></td>
                                    <td>
                                        <?php
                                        setlocale(LC_TIME, "spanish");
                                        $Nueva_Fecha = date("d-m-Y", strtotime($row['date']));
                                        echo strftime("%d de %B de %Y", strtotime($Nueva_Fecha));
                                        ?>
                                    </td>
                                    <td>
                                        <span class="label label-lg font-weight-bold label-light-warning label-inline" style="color:#000 !important;">Crédito</span>
                                        <?php if ($is_overdue): ?>
                                            <span class="label label-light-danger label-inline ml-1" style="color:#000 !important;">Vencido</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><b><?php echo $plazo;?></b></td>
                                    <td>
                                        <?php if ($due): ?>
                                            <b class="<?php echo $is_overdue ? 'text-danger' : '';?>"><?php echo date('d/m/Y', strtotime($due));?></b>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo $this->crud_model->getName('admin', $row['responsable']);?></td>
                                    <td><?php echo $moneda.number_format($row['total'],2,'.',',');?></td>
                                    <td><?php echo $moneda.number_format($pend,2,'.',',');?></td>
                                    <td>
                                        <div class="d-flex flex-shrink-0">
                                            <a href="<?php echo base_url().'admin/detalles_creditos_prov/'.$row['code'];?>" class="btn btn-icon btn-bg-light btn-active-color-primary btn-sm me-1" data-toggle="tooltip" title="" data-original-title="Detalles del crédito">
                                                <span class="svg-icon svg-icon-primary svg-icon-2x">
                                                    <svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="24px" height="24px" viewBox="0 0 24 24" version="1.1">
                                                        <g stroke="none" stroke-width="1" fill="none" fill-rule="evenodd">
                                                            <rect x="0" y="0" width="24" height="24"></rect>
                                                            <circle fill="#000000" opacity="0.3" cx="12" cy="12" r="10"></circle>
                                                            <rect fill="#000000" x="11" y="10" width="2" height="7" rx="1"></rect>
                                                            <rect fill="#000000" x="11" y="7" width="2" height="2" rx="1"></rect>
                                                        </g>
                                                    </svg>
                                                </span>
                                            </a>
                                            &nbsp;
                                            <a href="<?php echo base_url().'admin/detalles_compra/'.$row['code'];?>" class="btn btn-icon btn-bg-light btn-active-color-info btn-sm" data-toggle="tooltip" title="" data-original-title="Ver compra">
                                                <span class="svg-icon svg-icon-primary svg-icon-2x">
                                                    <svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="24px" height="24px" viewBox="0 0 24 24" version="1.1">
                                                        <g stroke="none" stroke-width="1" fill="none" fill-rule="evenodd">
                                                            <rect x="0" y="0" width="24" height="24" />
                                                            <path d="M4,9.67471811 L10.880262,13.6470401 C10.9546832,13.690014 11.0320677,13.72057 11.1118507,13.7403214 L11.1118507,21.4114456 L4.29404148,17.4767636 C4.11167433,17.3717356 4,17.1766231 4,16.9627453 L4,9.67471811 Z M20,9.56911722 L13.1118507,13.7403214 C13.1916337,13.72057 13.2690181,13.690014 13.3434394,13.6470401 L20,9.56911722 Z"
                                                                  fill="#000000" />
                                                            <path d="M4.27865668,7.45001007 L11.1118507,11.3533316 L18.0172419,7.41099555 C18.159447,7.33134052 18.1199757,7.1181235 17.9537519,7.08735611 C17.8796767,7.07407719 17.8044826,7.0986927 17.7447491,7.15306009 L11.1118507,12.8172055 L4.41142158,7.17402026 C4.1979992,7.00776929 3.89356044,7.21699454 4.02702662,7.47208758 C4.0661122,7.54664591 4.12628975,7.60743056 4.20584925,7.64485836 L4.27865668,7.45001007 Z"
                                                                  fill="#000000" opacity="0.3" />
                                                        </g>
                                                    </svg>
                                                </span>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach;?>
                            </tbody>
                        </table>
                    </div>

                    <?php else: ?>
                    <center>
                        <h3>Sin créditos activos</h3><br>
                        <img src="<?php echo base_url();?>uploads/empty.jpg" style="max-width: 200px; margin-top: 75px; margin-bottom:125px;">
                    </center>
                    <?php endif;?>

                </div>
            </div>
        </div>
    </div>
</div>
