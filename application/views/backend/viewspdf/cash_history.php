<!doctype html>
<?php ini_set("memory_limit","500M");?>
<html>
    <head>
        <meta charset="utf-8">
    </head>
    <?php
        $moneda = $this->crud_model->get_info('moneda');
        if (!isset($branch_id) || $branch_id === '' || $branch_id === null) {
            $branch_id = $this->session->userdata('branch_id');
        }
        if (!isset($date_initial) || $date_initial == '') $date_initial = date('Y-m-d');
        if (!isset($date_final) || $date_final == '') $date_final = date('Y-m-d');

        $branch = $this->db->get_where('branch', array('branch_id' => $branch_id))->row();
        $branch_name = $branch ? $branch->name : 'Sucursal';

        $datoss = $this->db->query(
            "SELECT * FROM `cash_history`
             WHERE branch_id = ?
             AND DATE(date_close) >= DATE(?)
             AND DATE(date_close) <= DATE(?)
             ORDER BY date_close DESC, time_close DESC",
            array((int)$branch_id, $date_initial, $date_final)
        );

        $total_inicial = 0;
        $total_final = 0;
        $total_diff = 0;
        $total_day = 0;
        $rows = $datoss->result_array();
        foreach ($rows as $r) {
            $total_inicial += floatval($r['amount_initial']);
            $total_final += floatval($r['amount_final']);
            $total_diff += floatval($r['difference_cash']);
            $total_day += isset($r['difference_day']) ? floatval($r['difference_day']) : 0;
        }
        setlocale(LC_TIME, "spanish");
    ?>
    <body>
        <header style="text-align: center; margin-top: -25px !important;">
            <img src="<?php echo base_url().'uploads/img/'.$this->crud_model->get_info('logo');?>" style="width: 75px; height: auto; border-radius: 15px;" />
            <div style="position:relative;">
                <b style="font-size: 12px;"><span><?php echo $this->crud_model->get_info('name');?></span></b>
                <p style="font-size: 12px; margin-top: 0px;">
                    <b><?php echo $this->crud_model->get_info('slogan');?></b><br>
                    <b><?php echo $this->crud_model->get_info('phone');?></b><br>
                    <b><?php echo $this->crud_model->get_info('email');?></b>
                </p>
            </div>
        </header>
        <main>
            <div style="width:100%; font-size: 16px; line-height: 24px; font-family: 'nunito'; color: #555;">
                <table cellpadding="0" cellspacing="0" style="width: 100%;line-height: inherit;text-align: left;">
                    <tr>
                        <td colspan="2">
                            <table style="width: 100%;line-height: inherit;text-align: left;">
                                <tr>
                                    <td style="padding-bottom: 10px; vertical-align: top;text-align:center;padding-top:5px;">
                                        <p style="text-transform:uppercase; margin:0;"><b><u>Resumen de cortes de caja</u></b></p>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td colspan="2">
                            <table style="width: 100%;line-height: inherit;text-align: left;">
                                <tr>
                                    <td style="padding-top:10px;padding-bottom: 10px;">
                                        <b style="font-size: 12px;">Generado por:
                                            <span><?php echo $this->crud_model->getName('admin', $this->session->userdata('login_user_id'));?></span></b>
                                        <p style="font-size: 12px; margin:2px 0;">Sucursal: <b><?php echo htmlspecialchars($branch_name);?></b></p>
                                        <p style="font-size: 12px; margin:2px 0;">Periodo:
                                            <b><?php echo date('d/m/Y', strtotime($date_initial));?></b>
                                            al
                                            <b><?php echo date('d/m/Y', strtotime($date_final));?></b>
                                        </p>
                                        <p style="font-size: 12px; margin:2px 0;">Fecha impresión:
                                            <b><?php echo date('d/m/Y h:i a');?></b>
                                        </p>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                </table>

                <table cellpadding="0" cellspacing="0" style="width:100%; margin-bottom:12px; border:1px solid #000;">
                    <tr>
                        <td style="padding:8px; font-size:12px; border-right:1px solid #000;"><b>Cortes:</b> <?php echo count($rows);?></td>
                        <td style="padding:8px; font-size:12px; border-right:1px solid #000;"><b>Suma inicial:</b> <?php echo $moneda.number_format($total_inicial,2,'.',',');?></td>
                        <td style="padding:8px; font-size:12px; border-right:1px solid #000;"><b>Suma final:</b> <?php echo $moneda.number_format($total_final,2,'.',',');?></td>
                        <td style="padding:8px; font-size:12px;"><b>Suma diferencias:</b> <?php echo $moneda.number_format($total_diff,2,'.',',');?></td>
                    </tr>
                </table>

                <table cellpadding="0" cellspacing="0"
                    style="border-bottom: 1px solid black; border-left: 1px solid black; border-top: 1px solid black;width: 100%;line-height: inherit;text-align: left;">
                    <tr>
                        <td style="border:1px solid black;background:#eee;font-style:italic;font-weight:bold;padding:5px;font-size:11px;">#</td>
                        <td style="border:1px solid black;background:#eee;font-style:italic;font-weight:bold;padding:5px;font-size:11px;">Responsable</td>
                        <td style="border:1px solid black;background:#eee;font-style:italic;font-weight:bold;padding:5px;font-size:11px;">Fecha / hora</td>
                        <td style="border:1px solid black;background:#eee;font-style:italic;font-weight:bold;padding:5px;font-size:11px;text-align:right;">Inicial</td>
                        <td style="border:1px solid black;background:#eee;font-style:italic;font-weight:bold;padding:5px;font-size:11px;text-align:right;">Final</td>
                        <td style="border:1px solid black;background:#eee;font-style:italic;font-weight:bold;padding:5px;font-size:11px;text-align:right;">Diferencia</td>
                        <td style="border:1px solid black;background:#eee;font-style:italic;font-weight:bold;padding:5px;font-size:11px;">Notas</td>
                    </tr>
                    <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="7" style="border:1px solid black;padding:12px;font-size:12px;text-align:center;">
                            Sin cortes en el periodo seleccionado.
                        </td>
                    </tr>
                    <?php else:
                        $n = 1;
                        foreach ($rows as $r):
                            $fecha = date('d/m/Y', strtotime($r['date_close']));
                            $hora = !empty($r['time_close']) ? date('h:i A', strtotime($r['time_close'])) : '';
                    ?>
                    <tr>
                        <td style="border:1px solid black;padding:6px;font-size:11px;"><?php echo $n++;?></td>
                        <td style="border:1px solid black;padding:6px;font-size:11px;"><?php echo $this->crud_model->getName('admin', $r['user_id']);?></td>
                        <td style="border:1px solid black;padding:6px;font-size:11px;"><?php echo $fecha.($hora ? ' '.$hora : '');?></td>
                        <td style="border:1px solid black;padding:6px;font-size:11px;text-align:right;"><?php echo $moneda.number_format($r['amount_initial'],2,'.',',');?></td>
                        <td style="border:1px solid black;padding:6px;font-size:11px;text-align:right;"><?php echo $moneda.number_format($r['amount_final'],2,'.',',');?></td>
                        <td style="border:1px solid black;padding:6px;font-size:11px;text-align:right;"><?php echo $moneda.number_format($r['difference_cash'],2,'.',',');?></td>
                        <td style="border:1px solid black;padding:6px;font-size:10px;"><?php echo htmlspecialchars($r['notes']);?></td>
                    </tr>
                    <?php endforeach; endif; ?>
                    <?php if (!empty($rows)): ?>
                    <tr>
                        <td colspan="3" style="border:1px solid black;padding:8px;font-size:12px;text-align:right;"><b>Totales</b></td>
                        <td style="border:1px solid black;padding:8px;font-size:12px;text-align:right;"><b><?php echo $moneda.number_format($total_inicial,2,'.',',');?></b></td>
                        <td style="border:1px solid black;padding:8px;font-size:12px;text-align:right;"><b><?php echo $moneda.number_format($total_final,2,'.',',');?></b></td>
                        <td style="border:1px solid black;padding:8px;font-size:12px;text-align:right;"><b><?php echo $moneda.number_format($total_diff,2,'.',',');?></b></td>
                        <td style="border:1px solid black;padding:8px;font-size:11px;"></td>
                    </tr>
                    <?php endif; ?>
                </table>
            </div>
        </main>
    </body>
</html>
