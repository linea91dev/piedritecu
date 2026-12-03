<!doctype html>
<?php
ini_set('memory_limit', '500M');
$this->crud_model->ensure_sales_credit_days_columns();
$moneda = $this->crud_model->get_info('moneda');
$nombre = $this->db->get_where('settings', array('type' => 'name'))->row()->description;
$direccion = '';
$de = $this->db->get_where('settings', array('type' => 'direccionemisor'));
if ($de->num_rows() > 0 && $de->row()->description != '') {
    $direccion = $de->row()->description;
} else {
    $direccion = $this->crud_model->get_info('address');
}
$mun = $this->db->get_where('settings', array('type' => 'municipio'));
$dep = $this->db->get_where('settings', array('type' => 'departamento'));
if ($mun->num_rows() > 0 && $mun->row()->description != '') {
    $direccion .= ' '.$mun->row()->description;
}
if ($dep->num_rows() > 0 && $dep->row()->description != '') {
    $direccion .= ', '.$dep->row()->description;
}
$nit_emp = $this->db->get_where('settings', array('type' => 'nit'))->row()->description;
$logo = $this->db->get_where('settings', array('type' => 'logo'))->row()->description;

$cliente = $this->db->get_where('client', array('client_id' => $client_id))->row();
$creditos = $this->crud_model->get_credits_client($client_id)->result_array();
$hoy = date('Y-m-d');
$hoy_ts = strtotime($hoy);

$sum_total = 0;
$sum_mora = 0;
$sum_abonado = 0;
$sum_saldo = 0;

$td = 'border:1px solid #333;padding:3px 4px;font-size:8px;';
$th = $td.'background:#eee;font-weight:bold;text-align:center;';
?>
<html>
<head>
    <meta charset="utf-8">
</head>
<body style="font-family: DejaVu Sans, sans-serif; color:#222; font-size:10px;">
    <table cellpadding="0" cellspacing="0" style="width:100%; margin-bottom:8px;">
        <tr>
            <td style="width:90px; vertical-align:top;">
                <?php if ($logo): ?>
                <img src="<?php echo base_url().'uploads/img/'.$logo;?>" style="width:75px; height:auto;" />
                <?php endif; ?>
            </td>
            <td style="vertical-align:top; padding-left:8px;">
                <div style="font-size:13px; font-weight:bold; text-transform:uppercase;"><?php echo htmlspecialchars($nombre);?></div>
                <div style="font-size:9px;"><?php echo htmlspecialchars($direccion);?></div>
                <div style="font-size:9px;">NIT: <?php echo htmlspecialchars($nit_emp);?></div>
            </td>
            <td style="width:220px; vertical-align:top; text-align:right;">
                <div style="font-size:12px; font-weight:bold;">ESTADO DE CUENTA #CREDITO</div>
                <div style="font-size:9px;">Fecha Impresion: <?php echo date('d/m/Y H:i');?></div>
            </td>
        </tr>
    </table>

    <table cellpadding="0" cellspacing="0" style="width:100%; margin-bottom:10px; font-size:9px;">
        <tr>
            <td style="width:55%; vertical-align:top;">
                <b>Cliente:</b> <?php echo $cliente ? htmlspecialchars(trim($cliente->name.' '.$cliente->last_name)) : '—';?><br>
                <b>NIT:</b> <?php echo $cliente ? htmlspecialchars($cliente->nit) : '—';?><br>
                <b>Teléfono:</b> <?php echo $cliente ? htmlspecialchars($cliente->phone) : '—';?>
            </td>
            <td style="width:45%; vertical-align:top;">
                <b>Dirección:</b> <?php echo $cliente ? htmlspecialchars($cliente->address) : '—';?><br>
                <b>Correo:</b> <?php echo ($cliente && !empty($cliente->email)) ? htmlspecialchars($cliente->email) : '';?>
            </td>
        </tr>
    </table>

    <table cellpadding="0" cellspacing="0" style="width:100%; border-collapse:collapse;">
        <thead>
            <tr>
                <th style="<?php echo $th;?>">ID</th>
                <th style="<?php echo $th;?>">NUMERO</th>
                <th style="<?php echo $th;?>">SERIE</th>
                <th style="<?php echo $th;?>">ENVIO</th>
                <th style="<?php echo $th;?>">NUMERO FEL</th>
                <th style="<?php echo $th;?>">FECHA</th>
                <th style="<?php echo $th;?>">DIAS CREDITO</th>
                <th style="<?php echo $th;?>">DIAS RESTANTES</th>
                <th style="<?php echo $th;?>">VENCIMIENTO</th>
                <th style="<?php echo $th;?>">ESTADO</th>
                <th style="<?php echo $th;?>">TOTAL</th>
                <th style="<?php echo $th;?>">MORA</th>
                <th style="<?php echo $th;?>">ABONADO</th>
                <th style="<?php echo $th;?>">SALDO</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($creditos as $row):
            $total = floatval($row['total']);
            $abonado = floatval($row['total_pagado']);
            $saldo = max(0, $total - $abonado);
            $mora = 0;

            $dias = isset($row['dias_credito']) ? (int)$row['dias_credito'] : 0;
            $due = !empty($row['date_due']) ? $row['date_due'] : $this->crud_model->calculate_sale_date_due($row['date'], $dias);
            if ($dias <= 0 && !empty($due) && !empty($row['date']) && $row['date'] !== '0000-00-00') {
                $dias = (int)round((strtotime($due) - strtotime($row['date'])) / 86400);
                if ($dias < 0) $dias = 0;
            }

            $dias_rest = '';
            $due_fmt = '—';
            $rest_color = '#222';
            if (!empty($due) && $due !== '0000-00-00') {
                $due_fmt = date('d/m/Y', strtotime($due));
                $dias_rest = (int)floor((strtotime($due) - $hoy_ts) / 86400);
                $rest_color = ($dias_rest >= 0) ? '#1a7f37' : '#c0392b';
            }

            $estado_txt = 'PENDIENTE';
            if ((int)$row['estado'] === 3) {
                $estado_txt = 'ANULADO';
            } elseif ((int)$row['estado'] === 2 || $saldo <= 0) {
                $estado_txt = 'PAGADO';
            } elseif ($dias_rest !== '' && $dias_rest < 0 && $saldo > 0) {
                $estado_txt = 'VENCIDO';
            }

            $numero_fel = !empty($row['numero_fel']) ? $row['numero_fel'] : '---';
            $serie_fel = !empty($row['serie_fel']) ? $row['serie_fel'] : '---';
            $numero = !empty($row['numero_fel']) ? $row['numero_fel'] : (!empty($row['code']) ? $row['code'] : $row['sales_id']);
            $envio = (!empty($row['shipping']) && (int)$row['shipping'] > 0) ? 'Si' : '---';

            $sum_total += $total;
            $sum_mora += $mora;
            $sum_abonado += $abonado;
            $sum_saldo += $saldo;
        ?>
            <tr>
                <td style="<?php echo $td;?> text-align:center;"><?php echo (int)$row['sales_id'];?></td>
                <td style="<?php echo $td;?> text-align:center;"><?php echo htmlspecialchars($numero);?></td>
                <td style="<?php echo $td;?> text-align:center;"><?php echo htmlspecialchars($serie_fel);?></td>
                <td style="<?php echo $td;?> text-align:center;"><?php echo htmlspecialchars($envio);?></td>
                <td style="<?php echo $td;?> text-align:center;"><?php echo htmlspecialchars($numero_fel);?></td>
                <td style="<?php echo $td;?> text-align:center;"><?php echo date('d/m/Y', strtotime($row['date']));?></td>
                <td style="<?php echo $td;?> text-align:center;"><?php echo (int)$dias;?></td>
                <td style="<?php echo $td;?> text-align:center; color:<?php echo $rest_color;?>; font-weight:bold;"><?php echo ($dias_rest === '') ? '—' : $dias_rest;?></td>
                <td style="<?php echo $td;?> text-align:center; color:<?php echo $rest_color;?>; font-weight:bold;"><?php echo $due_fmt;?></td>
                <td style="<?php echo $td;?> text-align:center;"><?php echo $estado_txt;?></td>
                <td style="<?php echo $td;?> text-align:right;"><?php echo number_format($total, 2, '.', ',');?></td>
                <td style="<?php echo $td;?> text-align:right;"><?php echo number_format($mora, 2, '.', ',');?></td>
                <td style="<?php echo $td;?> text-align:right;"><?php echo number_format($abonado, 2, '.', ',');?></td>
                <td style="<?php echo $td;?> text-align:right;"><?php echo number_format($saldo, 2, '.', ',');?></td>
            </tr>
        <?php endforeach; ?>
            <tr>
                <td colspan="10" style="<?php echo $td;?> text-align:right; font-weight:bold;">TOTALES</td>
                <td style="<?php echo $td;?> text-align:right; font-weight:bold;"><?php echo $moneda.number_format($sum_total, 2, '.', ',');?></td>
                <td style="<?php echo $td;?> text-align:right; font-weight:bold;"><?php echo $moneda.number_format($sum_mora, 2, '.', ',');?></td>
                <td style="<?php echo $td;?> text-align:right; font-weight:bold;"><?php echo $moneda.number_format($sum_abonado, 2, '.', ',');?></td>
                <td style="<?php echo $td;?> text-align:right; font-weight:bold;"><?php echo $moneda.number_format($sum_saldo, 2, '.', ',');?></td>
            </tr>
        </tbody>
    </table>
</body>
</html>
