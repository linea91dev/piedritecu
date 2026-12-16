<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; color:#333; font-size:10px; }
        .title { text-align:center; font-size:13px; font-weight:bold; text-transform:uppercase; margin:8px 0; }
        table.grid { width:100%; border-collapse:collapse; margin-bottom:10px; }
        table.grid th, table.grid td { border:1px solid #000; padding:3px 4px; font-size:9px; }
        table.grid th { background:#eee; }
        .right { text-align:right; }
        .section { font-size:12px; font-weight:bold; margin:12px 0 4px; border-bottom:1px solid #000; }
    </style>
</head>
<body>
<?php
    $moneda = $this->crud_model->get_info('moneda');
    $rows = isset($cierre['rows']) ? $cierre['rows'] : array();
    $por_camion = isset($cierre['por_camion']) ? $cierre['por_camion'] : array();
    $totales = isset($cierre['totales']) ? $cierre['totales'] : array('viajes'=>0,'flete'=>0,'extra'=>0,'total'=>0);
?>
<header style="text-align:center; margin-top:-10px;">
    <img src="<?php echo base_url().'uploads/img/'.$this->crud_model->get_info('logo');?>" style="width:60px; height:auto;" />
    <div>
        <b style="font-size:12px;"><?php echo $this->crud_model->get_info('name');?></b><br>
        <span style="font-size:10px;"><?php echo $this->crud_model->get_info('slogan');?></span>
    </div>
</header>
<p class="title">Cierre de entregas</p>
<p>
    Periodo: <b><?php echo date('d/m/Y', strtotime($date_initial));?></b>
    al <b><?php echo date('d/m/Y', strtotime($date_final));?></b>
    · Impresión: <?php echo date('d/m/Y h:i a');?>
</p>
<p>
    Viajes: <b><?php echo (int)$totales['viajes'];?></b>
    · Flete: <b><?php echo $moneda.number_format($totales['flete'],2,'.',',');?></b>
    · Extra: <b><?php echo $moneda.number_format($totales['extra'],2,'.',',');?></b>
    · Total: <b><?php echo $moneda.number_format($totales['total'],2,'.',',');?></b>
</p>

<div class="section">Acumulado por camión</div>
<table class="grid">
    <thead>
        <tr>
            <th>Camión</th>
            <th>Viajes</th>
            <th class="right">Flete</th>
            <th class="right">Extra</th>
            <th class="right">Total</th>
        </tr>
    </thead>
    <tbody>
    <?php if (empty($por_camion)): ?>
        <tr><td colspan="5" style="text-align:center;">Sin datos</td></tr>
    <?php else: foreach ($por_camion as $c): ?>
        <tr>
            <td><?php echo htmlspecialchars($c['camion']);?></td>
            <td><?php echo (int)$c['viajes'];?></td>
            <td class="right"><?php echo $moneda.number_format($c['flete'],2,'.',',');?></td>
            <td class="right"><?php echo $moneda.number_format($c['extra'],2,'.',',');?></td>
            <td class="right"><?php echo $moneda.number_format($c['total'],2,'.',',');?></td>
        </tr>
    <?php endforeach; endif; ?>
    </tbody>
</table>

<div class="section">Detalle por factura / viaje</div>
<table class="grid">
    <thead>
        <tr>
            <th>Fecha</th>
            <th>Factura</th>
            <th>Tipo</th>
            <th>Cliente</th>
            <th>Camión</th>
            <th>Productos</th>
            <th class="right">Flete viaje</th>
            <th class="right">Flete venta</th>
        </tr>
    </thead>
    <tbody>
    <?php if (empty($rows)): ?>
        <tr><td colspan="8" style="text-align:center;">Sin entregas</td></tr>
    <?php else: foreach ($rows as $r): ?>
        <tr>
            <td><?php echo date('d/m/Y H:i', strtotime($r['fecha']));?></td>
            <td><?php echo htmlspecialchars($r['factura']);?><br><small><?php echo htmlspecialchars($r['sale_code']);?></small></td>
            <td><?php echo htmlspecialchars($r['tipo_pago']);?></td>
            <td><?php echo htmlspecialchars($r['cliente']);?></td>
            <td><?php echo htmlspecialchars($r['camion']);?></td>
            <td><?php echo htmlspecialchars($r['productos']);?></td>
            <td class="right"><?php echo $moneda.number_format($r['flete_viaje'],2,'.',',');?></td>
            <td class="right"><?php echo $moneda.number_format($r['flete_venta'],2,'.',',');?></td>
        </tr>
    <?php endforeach; endif; ?>
    </tbody>
</table>
</body>
</html>
