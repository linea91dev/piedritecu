<!doctype html>
<?php ini_set("memory_limit","500M");?>
<html>
    <head>
        <meta charset="utf-8">
        <style>
            body { font-family: DejaVu Sans, sans-serif; color:#333; font-size:11px; }
            .section-title { font-size:13px; font-weight:bold; margin:14px 0 6px; text-transform:uppercase; border-bottom:1px solid #000; padding-bottom:3px; }
            .sub-title { font-size:12px; font-weight:bold; margin:10px 0 4px; }
            table.grid { width:100%; border-collapse:collapse; margin-bottom:8px; }
            table.grid th, table.grid td { border:1px solid #000; padding:4px 5px; font-size:10px; }
            table.grid th { background:#eee; font-style:italic; }
            .right { text-align:right; }
            .muted { color:#666; }
            /* Sin page-break-inside:avoid ni caja con borde completo: mPDF deja hojas en blanco */
            .corte-box { border-top:2px solid #000; padding:8px 0 4px; margin:10px 0 6px; page-break-inside:auto; }
            .corte-box-title { font-size:12px; font-weight:bold; margin:0 0 6px; page-break-after:avoid; }
            .tot-line { font-size:10px; margin:2px 0; }
            thead { display: table-header-group; }
            tr { page-break-inside: avoid; }
        </style>
    </head>
    <?php
        $moneda = $this->crud_model->get_info('moneda');
        if (!isset($branch_id) || $branch_id === '' || $branch_id === null) {
            $branch_id = $this->session->userdata('branch_id');
        }
        if (!isset($date_initial) || $date_initial == '') $date_initial = date('Y-m-d');
        if (!isset($date_final) || $date_final == '') $date_final = date('Y-m-d');
        if (!isset($rows) || !is_array($rows)) $rows = array();
        if (!isset($detalles) || !is_array($detalles)) $detalles = array();

        $branch = $this->db->get_where('branch', array('branch_id' => $branch_id))->row();
        $branch_name = $branch ? $branch->name : 'Sucursal';

        $total_inicial = 0;
        $total_final = 0;
        $total_diff = 0;
        foreach ($rows as $r) {
            $total_inicial += floatval($r['amount_initial']);
            $total_final += floatval($r['amount_final']);
            $total_diff += floatval($r['difference_cash']);
        }

        if (!function_exists('pdf_corte_estado')) {
            function pdf_corte_estado($estado) {
                $map = array(1=>'Crédito',2=>'Completada',3=>'Anulada',4=>'Cambio',5=>'Aplicado',6=>'Error FEL');
                return isset($map[$estado]) ? $map[$estado] : 'N/A';
            }
        }

        if (!function_exists('pdf_table_ventas')) {
            function pdf_table_ventas($rows, $moneda, $total) {
                if (empty($rows)) {
                    echo '<p class="muted" style="margin:4px 0 8px;">Sin registros.</p>';
                    return;
                }
                echo '<table class="grid"><thead><tr>';
                echo '<th>Código</th><th>Fecha</th><th>Cliente</th><th>Estado</th><th>FEL</th><th class="right">Total</th>';
                echo '</tr></thead><tbody>';
                foreach ($rows as $v) {
                    $fel = isset($v['FEL']) ? (int)$v['FEL'] : 0;
                    $fh = date('d/m/Y', strtotime($v['date']));
                    if (!empty($v['time'])) $fh .= ' '.date('H:i', strtotime($v['time']));
                    echo '<tr>';
                    echo '<td>'.htmlspecialchars($v['code']).'</td>';
                    echo '<td>'.$fh.'</td>';
                    echo '<td>'.htmlspecialchars($v['name']).'</td>';
                    echo '<td>'.pdf_corte_estado((int)$v['estado']).'</td>';
                    echo '<td>'.($fel === 1 ? 'Sí' : 'No').'</td>';
                    echo '<td class="right">'.$moneda.number_format($v['total'],2,'.',',').'</td>';
                    echo '</tr>';
                }
                echo '</tbody><tfoot><tr>';
                echo '<td colspan="5" class="right"><b>Total</b></td>';
                echo '<td class="right"><b>'.$moneda.number_format($total,2,'.',',').'</b></td>';
                echo '</tr></tfoot></table>';
            }
        }
    ?>
    <body>
        <header style="text-align: center; margin-top: -15px;">
            <img src="<?php echo base_url().'uploads/img/'.$this->crud_model->get_info('logo');?>" style="width: 70px; height: auto;" />
            <div>
                <b style="font-size: 12px;"><?php echo $this->crud_model->get_info('name');?></b>
                <p style="font-size: 11px; margin:2px 0;">
                    <?php echo $this->crud_model->get_info('slogan');?><br>
                    <?php echo $this->crud_model->get_info('phone');?> · <?php echo $this->crud_model->get_info('email');?>
                </p>
            </div>
        </header>

        <p style="text-align:center; text-transform:uppercase; margin:8px 0 4px;"><b><u>Resumen de cortes de caja</u></b></p>
        <p style="font-size:11px; margin:2px 0;">
            Generado por: <b><?php echo $this->crud_model->getName('admin', $this->session->userdata('login_user_id'));?></b>
            · Sucursal: <b><?php echo htmlspecialchars($branch_name);?></b>
        </p>
        <p style="font-size:11px; margin:2px 0;">
            Periodo: <b><?php echo date('d/m/Y', strtotime($date_initial));?></b>
            al <b><?php echo date('d/m/Y', strtotime($date_final));?></b>
            · Impresión: <b><?php echo date('d/m/Y h:i a');?></b>
        </p>

        <table class="grid" style="margin-top:10px;">
            <tr>
                <td><b>Cortes:</b> <?php echo count($rows);?></td>
                <td><b>Suma inicial:</b> <?php echo $moneda.number_format($total_inicial,2,'.',',');?></td>
                <td><b>Suma final:</b> <?php echo $moneda.number_format($total_final,2,'.',',');?></td>
                <td><b>Suma diferencias:</b> <?php echo $moneda.number_format($total_diff,2,'.',',');?></td>
            </tr>
        </table>

        <div class="section-title">Listado de cortes</div>
        <table class="grid">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Responsable</th>
                    <th>Fecha / hora</th>
                    <th class="right">Inicial</th>
                    <th class="right">Final</th>
                    <th class="right">Diferencia</th>
                    <th>Notas</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($rows)): ?>
                <tr><td colspan="7" style="text-align:center;">Sin cortes en el periodo.</td></tr>
            <?php else:
                $n = 1;
                foreach ($rows as $r):
                    $fecha = date('d/m/Y', strtotime($r['date_close']));
                    $hora = !empty($r['time_close']) ? date('h:i A', strtotime($r['time_close'])) : '';
            ?>
                <tr>
                    <td><?php echo $n++;?></td>
                    <td><?php echo $this->crud_model->getName('admin', $r['user_id']);?></td>
                    <td><?php echo $fecha.($hora ? ' '.$hora : '');?></td>
                    <td class="right"><?php echo $moneda.number_format($r['amount_initial'],2,'.',',');?></td>
                    <td class="right"><?php echo $moneda.number_format($r['amount_final'],2,'.',',');?></td>
                    <td class="right"><?php echo $moneda.number_format($r['difference_cash'],2,'.',',');?></td>
                    <td><?php echo htmlspecialchars($r['notes']);?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
            <?php if (!empty($rows)): ?>
            <tfoot>
                <tr>
                    <td colspan="3" class="right"><b>Totales</b></td>
                    <td class="right"><b><?php echo $moneda.number_format($total_inicial,2,'.',',');?></b></td>
                    <td class="right"><b><?php echo $moneda.number_format($total_final,2,'.',',');?></b></td>
                    <td class="right"><b><?php echo $moneda.number_format($total_diff,2,'.',',');?></b></td>
                    <td></td>
                </tr>
            </tfoot>
            <?php endif; ?>
        </table>

        <?php if (!empty($detalles)): ?>
        <div class="section-title">Detalle por corte</div>
        <?php foreach ($detalles as $idx => $det):
            $corte = $det['corte'];
            $tot = $det['totales'];
            $fecha = date('d/m/Y', strtotime($corte->date_close));
            $hora = !empty($corte->time_close) ? date('h:i A', strtotime($corte->time_close)) : '';
        ?>
        <div class="corte-box">
            <p class="corte-box-title">
                Corte #<?php echo ($idx + 1);?> —
                <?php echo $this->crud_model->getName('admin', $corte->user_id);?> —
                <?php echo $fecha.($hora ? ' '.$hora : '');?>
            </p>
            <p class="tot-line">
                Periodo: <?php echo date('d/m/Y H:i', strtotime($det['from']));?>
                — <?php echo date('d/m/Y H:i', strtotime($det['to']));?>
                · Inicial: <b><?php echo $moneda.number_format($corte->amount_initial,2,'.',',');?></b>
                · Final: <b><?php echo $moneda.number_format($corte->amount_final,2,'.',',');?></b>
                · Diff: <b><?php echo $moneda.number_format($corte->difference_cash,2,'.',',');?></b>
            </p>
            <?php if (!empty($corte->notes)): ?>
            <p class="tot-line">Notas: <?php echo htmlspecialchars($corte->notes);?></p>
            <?php endif; ?>

            <div class="sub-title">Ventas (<?php echo count($det['ventas']);?>)</div>
            <?php pdf_table_ventas($det['ventas'], $moneda, $tot['ventas']); ?>

            <div class="sub-title">Ventas con FEL (<?php echo count($det['ventas_fel']);?>)</div>
            <?php pdf_table_ventas($det['ventas_fel'], $moneda, $tot['fel']); ?>

            <div class="sub-title">Ventas sin FEL (<?php echo count($det['ventas_sin_fel']);?>)</div>
            <?php pdf_table_ventas($det['ventas_sin_fel'], $moneda, $tot['sin_fel']); ?>

            <div class="sub-title">Ventas anuladas (<?php echo count($det['ventas_anuladas']);?>)</div>
            <?php pdf_table_ventas($det['ventas_anuladas'], $moneda, $tot['anuladas']); ?>

            <div class="sub-title">Ventas cobradas (<?php echo count($det['ventas_cobradas']);?>)</div>
            <?php pdf_table_ventas($det['ventas_cobradas'], $moneda, $tot['cobradas']); ?>

            <div class="sub-title">Cobros de crédito (<?php echo count($det['cobros_credito']);?>)</div>
            <?php if (empty($det['cobros_credito'])): ?>
                <p class="muted" style="margin:4px 0 8px;">Sin registros.</p>
            <?php else: ?>
                <table class="grid">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th>Venta</th>
                            <th>Cliente</th>
                            <th>Método</th>
                            <th class="right">Monto</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($det['cobros_credito'] as $c): ?>
                        <tr>
                            <td><?php echo date('d/m/Y H:i', strtotime($c['datetime']));?></td>
                            <td><?php echo htmlspecialchars($c['sale_code']);?></td>
                            <td><?php echo htmlspecialchars($c['client_name']);?></td>
                            <td><?php echo htmlspecialchars(isset($c['method']) ? $c['method'] : '—');?></td>
                            <td class="right"><?php echo $moneda.number_format($c['amount'],2,'.',',');?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="4" class="right"><b>Total cobros</b></td>
                            <td class="right"><b><?php echo $moneda.number_format($tot['cobros'],2,'.',',');?></b></td>
                        </tr>
                    </tfoot>
                </table>
            <?php endif; ?>

            <div class="sub-title">Gastos (<?php echo count($det['gastos']);?>)</div>
            <?php if (empty($det['gastos'])): ?>
                <p class="muted" style="margin:4px 0 8px;">Sin registros.</p>
            <?php else: ?>
                <table class="grid">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th>Concepto</th>
                            <th>Método</th>
                            <th class="right">Monto</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($det['gastos'] as $g):
                        $gd = !empty($g['datetime']) ? $g['datetime'] : $g['date'];
                        $concepto = '';
                        if (!empty($g['details'])) $concepto = $g['details'];
                        elseif (!empty($g['description'])) $concepto = $g['description'];
                        elseif (!empty($g['provider'])) $concepto = $g['provider'];
                        else $concepto = '—';
                        $metodo = (isset($g['origin']) && (int)$g['origin'] > 0) ? 'Banco/Cuenta' : 'Efectivo';
                    ?>
                        <tr>
                            <td><?php echo date('d/m/Y H:i', strtotime($gd));?></td>
                            <td><?php echo htmlspecialchars($concepto);?></td>
                            <td><?php echo $metodo;?></td>
                            <td class="right"><?php echo $moneda.number_format($g['amount'],2,'.',',');?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="3" class="right"><b>Total gastos</b></td>
                            <td class="right"><b><?php echo $moneda.number_format($tot['gastos'],2,'.',',');?></b></td>
                        </tr>
                    </tfoot>
                </table>
            <?php endif; ?>

            <div class="sub-title">Compras (<?php echo count($det['compras']);?>)</div>
            <?php if (empty($det['compras'])): ?>
                <p class="muted" style="margin:4px 0 8px;">Sin registros.</p>
            <?php else: ?>
                <table class="grid">
                    <thead>
                        <tr>
                            <th>Código</th>
                            <th>Fecha</th>
                            <th>Proveedor</th>
                            <th class="right">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($det['compras'] as $p): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($p['code']);?></td>
                            <td><?php echo date('d/m/Y', strtotime($p['date']));?></td>
                            <td><?php
                                if (!empty($p['provider'])) {
                                    echo htmlspecialchars($this->crud_model->getSingleName('provider', $p['provider']));
                                } else {
                                    echo '—';
                                }
                            ?></td>
                            <td class="right"><?php echo $moneda.number_format($p['total'],2,'.',',');?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="3" class="right"><b>Total compras</b></td>
                            <td class="right"><b><?php echo $moneda.number_format($tot['compras'],2,'.',',');?></b></td>
                        </tr>
                    </tfoot>
                </table>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
    </body>
</html>
