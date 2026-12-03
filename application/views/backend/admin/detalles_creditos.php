<?php
$data = $this->crud_model->get_credits_client($client_id);
$moneda = $this->crud_model->get_info("moneda");
$this->crud_model->ensure_sales_credit_days_columns();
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
    $dias = isset($cr['dias_credito']) ? (int)$cr['dias_credito'] : 0;
    if (!isset($resumen[$dias])) $dias = 0;
    $pend = max(0, floatval($cr['total']) - floatval($cr['total_pagado']));
    $resumen[$dias]['count']++;
    $resumen[$dias]['total'] += floatval($cr['total']);
    $resumen[$dias]['pendiente'] += $pend;
    if ((int)$cr['estado'] === 1 && $pend > 0) {
        $activos++;
        $due = !empty($cr['date_due']) ? $cr['date_due'] : null;
        if ($due && $due < $hoy) $vencidos++;
    }
}
?>
<div class="container-fluid">
    <div class="row">
        <div class="col-xl-12">
            <div class="card card-custom">
                <div class="card-header flex-wrap border-0 pt-6 pb-0">
                    <div class="card-title">
                        <h3 class="card-label">Créditos
                            <span class="d-block text-muted pt-2 font-size-sm">Historial de créditos y plazos de vencimiento.</span>
                        </h3>
                    </div>
                    <div>
                        <a href="<?php echo  base_url().'admin/clientes/' ;?>"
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
                            </span> Regresar a clientes
                        </a>
                    </div>
                    <?php if(count($creditos_rows) > 0):?>
                    <div class="card-toolbar">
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
                                        <a href="<?php echo base_url().'admin/export_excel/estado_cuenta_credito/'.$client_id;?>" class="navi-link" target="_blank">
                                            <span class="navi-icon">
                                                <i class="la la-file-excel-o"></i>
                                            </span>
                                            <span class="navi-text">Excel</span>
                                        </a>
                                    </li>
                                    <li class="navi-item">
                                        <a href="<?php echo base_url().'admin/export_pdf/estado_cuenta_credito/'.$client_id;?>" class="navi-link" target="_blank">
                                            <span class="navi-icon">
                                                <i class="la la-file-pdf-o"></i>
                                            </span>
                                            <span class="navi-text">PDF</span>
                                        </a>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </div>
                    <?php endif;?>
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

                    <form class="mb-15">
                        <div class="row mb-6">

                            <div class="col-lg-3 mb-lg-0 mb-6">
                                <label>Fecha:</label>
                                <input type="text" class="form-control datatable-input" placeholder="23 de Octubre del 2021" data-col-index="1">
                            </div>

                            <div class="col-lg-3 mb-lg-0 mb-6">
                                <label>Cliente:</label>
                                <input type="text" class="form-control datatable-input" placeholder="Andrea Norato" data-col-index="3">
                            </div>

                            <div class="col-lg-3 mb-lg-0 mb-6">
                                <label>Vendedor:</label>
                                <input type="text" class="form-control datatable-input" placeholder="Victor Corado" data-col-index="5">
                            </div>

                        </div>
                        <div class="row mt-8">
                            <div class="col-lg-12">
                                <button class="btn btn-primary btn-primary--icon" id="kt_search">
                                    <span>
                                        <i class="la la-search"></i>
                                        <span>Buscar</span>
                                    </span>
                                </button>&nbsp;&nbsp;
                                <button class="btn btn-secondary btn-secondary--icon" id="kt_reset">
                                    <span>
                                        <i class="la la-close"></i>
                                        <span>Limpiar</span>
                                    </span>
                                </button>
                            </div>
                        </div>
                    </form>
                    <div class="table-responsive">
                        <table class="table table-bordered dataTable no-footer dtr-inline" id="kt_datatable">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Fecha</th>
                                    <th>Estado</th>
                                    <th>Cliente</th>
                                    <th>Plazo</th>
                                    <th>Vencimiento</th>
                                    <th>Vendedor</th>
                                    <th>Total</th>
                                    <th>Pendiente</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody id='table'>
                                <?php $n=1; foreach($creditos_rows as $row):
                                    $dias = isset($row['dias_credito']) ? (int)$row['dias_credito'] : 0;
                                    $plazo = $this->crud_model->get_sale_credit_plazo_label($dias);
                                    $due = !empty($row['date_due']) ? $row['date_due'] : $this->crud_model->calculate_sale_date_due($row['date'], $dias);
                                    $pend = max(0, floatval($row['total']) - floatval($row['total_pagado']));
                                    $is_overdue = ((int)$row['estado'] === 1 && $pend > 0 && !empty($due) && $due < $hoy);
                                ?>
                                <tr>
                                    <td>
                                        <?php echo $n++; ?>
                                    </td>
                                    <td>
                                        <?php setlocale(LC_TIME, "spanish");
                                        $Nueva_Fecha = date("d-m-Y", strtotime( $row['date'] ));				
                                        $Mes_Anyo = strftime("%d de %B de %Y", strtotime($Nueva_Fecha)); 
                                        echo $Mes_Anyo?>
                                    </td>
                                    <td>
                                        <span class="label label-lg font-weight-bold label-light-<?php if($row['estado'] == 1){ echo 'warning';}elseif($row['estado'] == 2){echo 'success';}elseif($row['estado'] == 3){echo 'danger';}?> label-inline" style="color:#000 !important;">
                                            <?php if($row['estado'] == 1){ echo 'Credito'; }elseif($row['estado'] == 2){ echo 'Completados' ; }elseif($row['estado'] == 3){echo 'Anulado';} else { echo 'N/A'; } ?>
                                        </span>
                                        <?php if ($is_overdue): ?>
                                            <span class="label label-light-danger label-inline ml-1" style="color:#000 !important;">Vencido</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="text-info"><b>
                                                <?php echo ($row['name']!='') ?  $row['name'] : 'Sin datos' ;?>
                                            </b></span></td>
                                    <td><span class="text-dark"><b><?php echo $plazo;?></b></span></td>
                                    <td>
                                        <?php if ($due): ?>
                                            <b class="<?php echo $is_overdue ? 'text-danger' : '';?>"><?php echo date('d/m/Y', strtotime($due));?></b>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php echo $this->crud_model->getName('admin', $row['responsable']);?>
                                    </td>
                                    <td>
                                        <?php echo $moneda.number_format($row['total'],2,'.',',');?>
                                    </td>
                                    <td>
                                        <?php echo $moneda.number_format($pend,2,'.',',');?>
                                    </td>
                                    <td>

                                        <div class="d-flex flex-shrink-0">

                                            &nbsp;
                                            <a href="<?php echo base_url().'admin/editar_venta/'.$row['code'];?>" data-toggle="tooltip" data-original-title="Editar Venta" class="btn btn-icon btn-bg-light btn-active-color-primary btn-sm me-1">
                                                <span class="svg-icon svg-icon-3">
                                                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none">
                                                        <path opacity="0.3"
                                                              d="M21.4 8.35303L19.241 10.511L13.485 4.755L15.643 2.59595C16.0248 2.21423 16.5426 1.99988 17.0825 1.99988C17.6224 1.99988 18.1402 2.21423 18.522 2.59595L21.4 5.474C21.7817 5.85581 21.9962 6.37355 21.9962 6.91345C21.9962 7.45335 21.7817 7.97122 21.4 8.35303ZM3.68699 21.932L9.88699 19.865L4.13099 14.109L2.06399 20.309C1.98815 20.5354 1.97703 20.7787 2.03189 21.0111C2.08674 21.2436 2.2054 21.4561 2.37449 21.6248C2.54359 21.7934 2.75641 21.9115 2.989 21.9658C3.22158 22.0201 3.4647 22.0084 3.69099 21.932H3.68699Z"
                                                              fill="#8950FC" />
                                                        <path d="M5.574 21.3L3.692 21.928C3.46591 22.0032 3.22334 22.0141 2.99144 21.9594C2.75954 21.9046 2.54744 21.7864 2.3789 21.6179C2.21036 21.4495 2.09202 21.2375 2.03711 21.0056C1.9822 20.7737 1.99289 20.5312 2.06799 20.3051L2.696 18.422L5.574 21.3ZM4.13499 14.105L9.891 19.861L19.245 10.507L13.489 4.75098L4.13499 14.105Z"
                                                              fill="#8950FC" />
                                                    </svg>
                                                </span>
                                            </a>

                                            &nbsp;
                                            <a href="<?php echo base_url().'admin/sale_details/'.$row['code'];?>" id="kt_quick_panel_toggle" class="btn btn-icon btn-bg-light btn-active-color-primary btn-sm me-1" data-toggle="tooltip" title="" data-original-title="Detalles">
                                                <span class="svg-icon svg-icon-primary svg-icon-2x">
                                                    <svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="24px" height="24px" viewBox="0 0 24 24" version="1.1">
                                                        <g stroke="none" stroke-width="1" fill="none" fill-rule="evenodd">
                                                            <rect x="0" y="0" width="24" height="24"></rect>
                                                            <circle fill="#000000" opacity="0.3" cx="12" cy="12" r="10">
                                                            </circle>
                                                            <rect fill="#000000" x="11" y="10" width="2" height="7" rx="1"></rect>
                                                            <rect fill="#000000" x="11" y="7" width="2" height="2" rx="1"></rect>
                                                        </g>
                                                    </svg>
                                                </span>
                                            </a>
                                            &nbsp;
                                            <a href="<?php echo base_url().'admin/export_pdf/venta/'.$row['code'];?>" class="btn btn-icon btn-bg-light btn-active-color-info btn-sm" data-toggle="tooltip" title="" data-original-title="Imprimir">
                                                <span class="svg-icon svg-icon-primary svg-icon-2x">
                                                    <svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="24px" height="24px" viewBox="0 0 24 24" version="1.1">
                                                        <g stroke="none" stroke-width="1" fill="none" fill-rule="evenodd">
                                                            <rect x="0" y="0" width="24" height="24" />
                                                            <path d="M16,17 L16,21 C16,21.5522847 15.5522847,22 15,22 L9,22 C8.44771525,22 8,21.5522847 8,21 L8,17 L5,17 C3.8954305,17 3,16.1045695 3,15 L3,8 C3,6.8954305 3.8954305,6 5,6 L19,6 C20.1045695,6 21,6.8954305 21,8 L21,15 C21,16.1045695 20.1045695,17 19,17 L16,17 Z M17.5,11 C18.3284271,11 19,10.3284271 19,9.5 C19,8.67157288 18.3284271,8 17.5,8 C16.6715729,8 16,8.67157288 16,9.5 C16,10.3284271 16.6715729,11 17.5,11 Z M10,14 L10,20 L14,20 L14,14 L10,14 Z"
                                                                  fill="#000000" />
                                                            <rect fill="#000000" opacity="0.3" x="8" y="2" width="8" height="2" rx="1" />
                                                        </g>
                                                    </svg>
                                                </span>
                                            </a>
                                            &nbsp;
                                            <a href="javascript:void(0);" data-toggle="tooltip" data-original-title="Eliminar venta" onclick="executeExample('<?php echo $row['code'];?>')" class="btn btn-icon btn-bg-light btn-active-color-info btn-sm">
                                                <span class="svg-icon svg-icon-primary svg-icon-2x">
                                                    <svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="24px" height="24px" viewBox="0 0 24 24" version="1.1">
                                                        <g stroke="none" stroke-width="1" fill="none" fill-rule="evenodd">
                                                            <rect x="0" y="0" width="24" height="24" />
                                                            <path d="M6,8 L18,8 L17.106535,19.6150447 C17.04642,20.3965405 16.3947578,21 15.6109533,21 L8.38904671,21 C7.60524225,21 6.95358004,20.3965405 6.89346498,19.6150447 L6,8 Z M8,10 L8.45438229,14.0894406 L15.5517885,14.0339036 L16,10 L8,10 Z" fill="#000000" fill-rule="nonzero" />
                                                            <path d="M14,4.5 L14,3.5 C14,3.22385763 13.7761424,3 13.5,3 L10.5,3 C10.2238576,3 10,3.22385763 10,3.5 L10,4.5 L5.5,4.5 C5.22385763,4.5 5,4.72385763 5,5 L5,5.5 C5,5.77614237 5.22385763,6 5.5,6 L18.5,6 C18.7761424,6 19,5.77614237 19,5.5 L19,5 C19,4.72385763 18.7761424,4.5 18.5,4.5 L14,4.5 Z"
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
                        <h3>Sin datos</h3><br>
                        <img src="<?php echo base_url();?>uploads/empty.jpg" style="max-width: 200px; margin-top: 75px; margin-bottom:125px;">
                    </center>
                    <?php endif;?>

                </div>
            </div>
        </div>
    </div>
</div>

<script type="text/javascript">
function search() {
    $name = $('#name').val();
    $status = $('#status').val();

    $.ajax({
        type: "POST",
        url: '<?php echo base_url();?>admin/search/ventas',
        data: {
            name: $name,
            status: $status,
        },
        success: function(response) {
            jQuery('#table').html(response);
        },
        error: function(e) {
            console.log("ERROR : ", e);
        }
    });
}




let timerInterval

function executeExample(_id) {
    Swal.fire({
        title: '¿Estás seguro?',
        text: "Se eliminará toda la información de la venta!.",
        icon: 'info',
        showCancelButton: true,
        confirmButtonColor: '#9fd13b',
        cancelButtonColor: '#fd4f57',
        confirmButtonText: 'Sí, eliminar',
        cancelButtonText: 'Cancelar'
    }).then((result) => {
        if (result.value) {
            Swal.fire({
                title: 'Eliminando información',
                type: 'success',
                icon: 'success',
                titleTextColor: '#000',
                html: 'Esta ventana se cerrará en <strong></strong>.',
                timer: 2000,
                onBeforeOpen: () => {
                    Swal.showLoading()
                    timerInterval = setInterval(() => {
                        Swal.getContent().querySelector('strong').textContent = Swal
                            .getTimerLeft()
                    }, 100)
                },
                onClose: () => {
                    clearInterval(timerInterval)
                }
            })
            location.href = "<?php echo base_url();?>admin/ventas/delete/" + _id + '/1';
        }
    })
}
</script>
