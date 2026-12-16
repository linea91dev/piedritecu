<?php if ( ! defined('BASEPATH')) exit('No direct script access allowed');

class Crud_model extends CI_Model {
	
    private $moneda = '';
	function __construct()
    {   
        parent::__construct();
        $this->load->library('excel');
        $moneda = $this->get_info("moneda");
    }
	
	function diferencia($id_)
	{
        return  $this->db->get_where('producto', array('id' => $id_))->row()->precio - $this->db->get_where('producto', array('id' => $id_))->row()->costo;
	}
	
	function get_local_ipv4() {
        $localIP = getHostByName(getHostName());
        return $localIP;
	}
	
    public function deleteAll_nots()
    {
        $data = $this->db->query("SELECT * FROM `notificacion` WHERE DATEDIFF(NOW(), date) > 30")->result_array();
        foreach($data as $row){
            $this->db->where('notificacion_id', $row['notificacion_id']);
            $this->db->delete('notificacion');
        }
    }

    public function search_email($email = '')
    {
        if ($email != "") {
            $credential = array('email' => $email);
            $admin_query = $this->db->get_where('admin', $credential);
            if ($admin_query->num_rows() > 0) {
                return 'success';
            }
        }
    }

    function get_nots_mes()
    {
        $user_id = $this->session->userdata('login_user_id');
        $data = $this->db->query("SELECT * FROM `notificacion` WHERE DATEDIFF(NOW(), date) <= 30 AND user_id = $user_id AND readed = 0 ORDER BY date DESC LIMIT 10");
        return $data;
    }

	function obtener_ganancia($inicial, $final)
	{
	    $total = 0;
	    $retornar = 0;
	    $this->db->where("status", 1);
        $this->db->where("fecha >=", $inicial);
        $this->db->where("fecha <=", $final);
        $this->db->where('id_sucursal', $this->session->userdata('id_sucursal'));
        $data  = $this->db->get('ganancias')->result_array();
        foreach($data as $row)
        {
            $total += $row['ganancia']; 
        }
        return $total;
	}
	
	function clear_cache()
	{
        $this->output->set_header('Cache-Control: no-store, no-cache, must-revalidate, post-check=0, pre-check=0');
        $this->output->set_header('Pragma: no-cache');
	}

    function get_dates_within_range($time_start , $time_end)
    {
        $begin      = new DateTime($time_start);
        $end        = new DateTime($time_end);
        $interval   = DateInterval::createFromDateString('1 day');
        $period     = new DatePeriod($begin, $interval, $end);
        return $period;
    }  

    function count_payroll_quincenas($date_start, $date_end)
    {
        try {
            $start = new DateTime($date_start);
            $end   = new DateTime($date_end);
        } catch (Exception $e) {
            return 0;
        }

        if ($end < $start) {
            return 0;
        }

        $count  = 0;
        $cursor = new DateTime($start->format('Y-m-01'));

        while ($cursor <= $end) {
            $year  = (int) $cursor->format('Y');
            $month = (int) $cursor->format('m');
            $q1_start = new DateTime(sprintf('%04d-%02d-01', $year, $month));
            $q1_end   = new DateTime(sprintf('%04d-%02d-15', $year, $month));
            $q2_start = new DateTime(sprintf('%04d-%02d-16', $year, $month));
            $q2_end   = new DateTime($cursor->format('Y-m-t'));

            if ($start <= $q1_end && $end >= $q1_start) {
                $count++;
            }
            if ($start <= $q2_end && $end >= $q2_start) {
                $count++;
            }

            $cursor->modify('first day of next month');
        }

        return $count;
    }

    function calculate_proportional_salary($monthly_salary, $date_start, $date_end)
    {
        $monthly_salary = (float) $monthly_salary;

        try {
            $start = new DateTime($date_start);
            $end   = new DateTime($date_end);
        } catch (Exception $e) {
            return 0;
        }

        if ($monthly_salary <= 0 || $end < $start) {
            return 0;
        }

        // Mes comercial 360/12 = 30 días; cada quincena paga exactamente 15 días.
        $quincenas = $this->count_payroll_quincenas($date_start, $date_end);
        $days      = $quincenas * 15;

        return round(($monthly_salary / 30) * $days, 2);
    }

    function get_employee_base_salary($employee, $payroll_name = 'Oficial')
    {
        if (is_array($employee)) {
            $salary = isset($employee['salary']) ? $employee['salary'] : 0;
            $complemento = isset($employee['complemento']) ? $employee['complemento'] : 0;
        } elseif (is_object($employee)) {
            $salary = isset($employee->salary) ? $employee->salary : 0;
            $complemento = isset($employee->complemento) ? $employee->complemento : 0;
        } else {
            return 0;
        }

        if ($payroll_name === 'Interna') {
            return max(0, (float) $complemento);
        }

        return max(0, (float) $salary);
    }

    function calculate_payroll_total($employees, $discounts, $advances, $remunerations, $date_start, $date_end, $other_discounts = array(), $payroll_name = '', $salaries = array())
    {
        if (!is_array($employees)) {
            return 0;
        }

        $has_other_discount = in_array($payroll_name, array('Oficial', 'Interna'), true);
        $total = 0;
        foreach ($employees as $index => $employee_id) {
            $employee = $this->db->select('salary, complemento, igss_suspendido')->get_where('admin', array('admin_id' => $employee_id))->row();
            if (!$employee) {
                continue;
            }

            if ($this->is_employee_igss_suspended($employee) && isset($salaries[$index]) && $salaries[$index] !== '') {
                $salary = max(0, (float) $salaries[$index]);
            } else {
                $salary = $this->calculate_proportional_salary($this->get_employee_base_salary($employee, $payroll_name), $date_start, $date_end);
            }
            $discount       = max(0, (float) (isset($discounts[$index]) ? $discounts[$index] : 0));
            $advance        = max(0, (float) (isset($advances[$index]) ? $advances[$index] : 0));
            $other_discount = $has_other_discount ? max(0, (float) (isset($other_discounts[$index]) ? $other_discounts[$index] : 0)) : 0;
            $remuneration   = max(0, (float) (isset($remunerations[$index]) ? $remunerations[$index] : 0));
            $total         += $salary - $discount - $advance - $other_discount + $remuneration;
        }

        return round($total, 2);
    }

    function calculate_bonus_salary($monthly_salary, $date_start, $date_end)
    {
        $monthly_salary = max(0, (float) $monthly_salary);

        try {
            $start = new DateTime($date_start);
            $end   = new DateTime($date_end);
        } catch (Exception $e) {
            return 0;
        }

        if ($monthly_salary <= 0 || $end < $start) {
            return 0;
        }

        $days = (int) $start->diff($end)->days + 1;
        if ($days >= 365) {
            return round($monthly_salary, 2);
        }

        return round($monthly_salary * ($days / 365), 2);
    }

    function calculate_bonus_payroll_total($employees, $salaries, $date_starts = array(), $date_ends = array(), $discounts = array(), $advances = array(), $remunerations = array())
    {
        if (!is_array($employees)) {
            return 0;
        }

        $total = 0;
        foreach ($employees as $index => $employee_id) {
            $employee = $this->db->select('salary')->get_where('admin', array('admin_id' => $employee_id))->row();
            if (!$employee) {
                continue;
            }

            $date_start = isset($date_starts[$index]) ? $date_starts[$index] : '';
            $date_end   = isset($date_ends[$index]) ? $date_ends[$index] : '';
            $base       = max(0, (float) $employee->salary);
            $salary     = $this->calculate_bonus_salary($base, $date_start, $date_end);
            $discount     = max(0, (float) (isset($discounts[$index]) ? $discounts[$index] : 0));
            $advance      = max(0, (float) (isset($advances[$index]) ? $advances[$index] : 0));
            $remuneration = max(0, (float) (isset($remunerations[$index]) ? $remunerations[$index] : 0));
            $total       += $salary - $discount - $advance + $remuneration;
        }

        return round($total, 2);
    }

    function parse_date_input($value)
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        foreach (array('d/m/Y', 'm/d/Y', 'Y-m-d') as $format) {
            $date = DateTime::createFromFormat('!'.$format, $value);
            $errors = DateTime::getLastErrors();
            if ($date && empty($errors['warning_count']) && empty($errors['error_count'])) {
                return $date->format('Y-m-d');
            }
        }

        $timestamp = strtotime($value);
        return $timestamp ? date('Y-m-d', $timestamp) : null;
    }

    function create_slug($string)
    {
        $slug = preg_replace('/[^A-Za-z0-9-]+/','-',$string);
        $slug = strtolower($slug);
        return $slug;
    }

	function get_image_url($type = '', $id = '') 
    {
        if (file_exists('uploads/' . $type . '_image/' . $id . '.png'))
            $image_url = base_url() . 'uploads/' . $type . '_image/' . $id . '.png';
        else
            $image_url = base_url() . 'uploads/user.png';
        return $image_url;
    }
	
	function get_type_name_by_id($type,$type_id='',$field='name')
	{
		return	$this->db->get_where($type,array($type.'_id'=>$type_id))->row()->$field;	
	}
	
	function slugify($text)
	{ 
		$text = preg_replace('~[^\\pL\d]+~u', '-', $text);
		$text = trim($text, '-');
		$text = strtolower($text);
		$text = preg_replace('~[^-\w]+~', '', $text);
		if (empty($text))
			return 'n-a';
		return $text;
	}
	
	function make_clickable_links($text)
	{
		return preg_replace('@(https?://([-\w\.]+)+(:\d+)?(/([\w/_\.-]*(\?\S+)?)?)?)@', '<a href="$1" target="_blank">$1</a>', $text);
	}
	
	function get_system_settings()
	{
		$query	=	$this->db->get('settings' );
		return $query->result_array();
	}

    function getCode() 
    {
        return strtoupper(substr(str_shuffle("0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ"), 0, 6)); 
    }

    function getCodeCotizacion() 
    {
        return  'CTZ'.strtoupper(substr(str_shuffle("0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ"), 0, 5)); 
    }

    function getCodeVenta() 
    {
        return  'VNT'.strtoupper(substr(str_shuffle("0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ"), 0, 6)); 
    }

    function getCodeEntrega() 
    {
        return  'NTRG'.strtoupper(substr(str_shuffle("0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ"), 0, 5)); 
    }
    
    function getCodeCompra() 
    {
        return  'CMPR'.strtoupper(substr(str_shuffle("0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ"), 0, 5)); 
    }

    function getCodeSolicitud() 
    {
        return  'SLCTD'.strtoupper(substr(str_shuffle("0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ"), 0, 5)); 
    }

    function getCodeDevolucion() 
    {
        return  'DVLCN'.strtoupper(substr(str_shuffle("0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ"), 0, 5)); 
    }

    function getCodePerdida() 
    {
        return  'PRDD'.strtoupper(substr(str_shuffle("0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ"), 0, 5)); 
    }
    function getCodeTraslado() 
    {
        return  'TRAS'.strtoupper(substr(str_shuffle("0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ"), 0, 5)); 
    }
    function getCodeIngreso() 
    {
        return  'INGR'.strtoupper(substr(str_shuffle("0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ"), 0, 5)); 
    }

    function getPassword() 
    {
        return strtoupper(substr(str_shuffle("0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ"), 0, 8)); 
    }

    function getPin() 
    {
        return strtoupper(substr(str_shuffle("0123456789"), 0, 6)); 
    }

    function total_cuentas()
    {
        $total = $this->db->query("SELECT sum(current_balance) as total FROM `account_bank`")->row()->total;
        return $total;
    }

    function ingresos_caja()
    {
        $branch_id = $this->session->userdata('branch_id');
        $date = date('Y-m-d');
        $total = $this->db->query("SELECT sum(total) as total FROM `sales` WHERE date = '$date' AND branch_id = '$branch_id' AND metodo = 'Efectivo' AND status = 1 AND estado = 2")->row()->total;
        return $total;
    }

    /** Ventas monetarias del día (contado, no crédito): efectivo + tarjeta + transferencia. */
    function ventas_monetario_dia($date = null)
    {
        $branch_id = $this->session->userdata('branch_id');
        if ($date === null) $date = date('Y-m-d');
        $total = $this->db->query(
            "SELECT SUM(total) AS total FROM `sales`
             WHERE DATE(date) = DATE(?)
             AND branch_id = ?
             AND status = 1
             AND credito = 0
             AND estado = 2",
            array($date, (int)$branch_id)
        )->row()->total;
        return floatval($total);
    }

    /** Total de ventas a crédito del día. */
    function ventas_credito_dia($date = null)
    {
        $branch_id = $this->session->userdata('branch_id');
        if ($date === null) $date = date('Y-m-d');
        $total = $this->db->query(
            "SELECT SUM(total) AS total FROM `sales`
             WHERE DATE(date) = DATE(?)
             AND branch_id = ?
             AND status = 1
             AND credito = 1
             AND estado = 1",
            array($date, (int)$branch_id)
        )->row()->total;
        return floatval($total);
    }
    
    function ingresos_credito()
    {
        return $this->ventas_credito_dia(date('Y-m-d'));
    }

    function ingresos_caja_date($date)
    {
        $branch_id = $this->session->userdata('branch_id');
        $total = $this->db->query("SELECT sum(total) as total FROM `sales` WHERE date = '$date' AND branch_id = '$branch_id' AND metodo = 'Efectivo' AND status = 1 AND estado = 2")->row()->total;
        return $total;
    }
    
    function ingresos_credito_date($date)
    {
        $branch_id = $this->session->userdata('branch_id');
        $total = $this->db->query("SELECT sum(total) as total FROM `sales` WHERE date = '$date' AND branch_id = '$branch_id' AND credito = 1 AND status = 1 AND estado = 1")->row()->total;
        return $total;
    }

    function get_price($price)
    {
            $ganancia = $this->db->get_where('settings', array('type'=>'ganancia'))->row()->description/100 ;
            $total = ($price * $ganancia)+$price;
            return $total;
        
    }


    function egresos_caja()
    {
        $branch_id = $this->session->userdata('branch_id');
        $date = date('Y-m-d');
        $total = $this->db->query("SELECT sum(amount) as total FROM `expense` where status = '1' AND date = '$date'")->row()->total;
        return $total;
    }

    function egresos_caja_date($date)
    {
        $branch_id = $this->session->userdata('branch_id');
        $date = date('Y-m-d');
        $total = $this->db->query("SELECT sum(amount) as total FROM `expense` where status = '1' AND date = '$date'")->row()->total;
        return $total;
    }

    function total_caja()
    {
        $branch_id = $this->session->userdata('branch_id');
        $total = $this->db->get_where("account_bank", array('bank_id' => 0, 'branch_id' =>$branch_id, 'status' => 1))->row()->current_balance;
        return $total;
    }

    /*function total_inventario(){
        $branch_id = $this->session->userdata('branch_id');
        $np = $this->db->query("SELECT sum(d.cost * d.amount) as total FROM `product_details` AS d INNER JOIN products AS p ON d.products_id = p.products_id WHERE d.branch_id = '$branch_id' AND d.type='1' AND d.status='1' AND p.status = 1")->row()->total;
        $traslado = $this->db->query("SELECT sum(d.cost * d.amount) as total FROM `product_details` AS d INNER JOIN products AS p ON d.products_id = p.products_id WHERE d.branch_id = '$branch_id' AND d.description LIKE 'Traslado%' AND d.type='0' AND p.status = 1")->row()->total;
        $venta = $this->db->query("SELECT sum(d.cost * d.amount) as total FROM `product_details` AS d INNER JOIN products AS p ON d.products_id = p.products_id WHERE d.branch_id = '$branch_id' AND d.description='Venta' AND d.type='0' AND d.status = '1' AND p.status = 1")->row()->total;
        $devol = $this->db->query("SELECT sum(d.cost * d.amount) as total FROM `product_details` AS d INNER JOIN products AS p ON d.products_id = p.products_id WHERE d.branch_id = '$branch_id' AND d.description='Devolución' AND d.type='3' AND p.status = 1")->row()->total;
        $perd = $this->db->query("SELECT sum(d.cost * d.amount) as total FROM `product_details` AS d INNER JOIN products AS p ON d.products_id = p.products_id WHERE d.branch_id = '$branch_id' AND d.description='Pérdida' AND d.type='4' AND p.status = 1")->row()->total;
        $compra = $this->db->query("SELECT sum(d.cost * d.amount) as total FROM `product_details` AS d INNER JOIN products AS p ON d.products_id = p.products_id WHERE d.branch_id = '$branch_id' AND d.type='2' AND d.description='Compra' AND p.status = 1")->row()->total;
        $ingresos = $this->db->query("SELECT sum(d.cost * d.amount) as total FROM `product_details` AS d INNER JOIN products AS p ON d.products_id = p.products_id WHERE d.branch_id = '$branch_id' AND d.type='2' AND d.description='Producto' AND p.status = 1")->row()->total;
        $total = (($np+$compra+$ingresos)-$traslado)-($venta + $devol + $perd);
        return number_format($total,2,'.',',');
        //return $venta;
    }*/
    function total_inventario(){
        $branch_id = $this->session->userdata('branch_id');
        $np = $this->db->query("SELECT sum(cost * amount) as total FROM `product_details` WHERE branch_id = '$branch_id' AND type='1' AND status='1'")->row()->total;
        $salidas = $this->db->query("SELECT sum(cost * amount) as total FROM `product_details` WHERE branch_id = '$branch_id' AND type='0' AND status='1'")->row()->total;
        $devol = $this->db->query("SELECT sum(cost * amount) as total FROM `product_details` WHERE branch_id = '$branch_id' AND description='Devolución' AND type='3' AND status='1'")->row()->total;
        $perd = $this->db->query("SELECT sum(cost * amount) as total FROM `product_details` WHERE branch_id = '$branch_id' AND description='Pérdida' AND type='4' AND status='1'")->row()->total;
        $compra = $this->db->query("SELECT sum(cost * amount) as total FROM `product_details` WHERE branch_id = '$branch_id' AND type='2' AND status='1'")->row()->total;
        $total = ($np+$compra)-($salidas + $devol + $perd);
        return number_format($total,2,'.',',');
        
    } 

    /*function total_bodega(){
        $branch_id = '0';
        $np = $this->db->query("SELECT sum(d.cost * d.amount) as total FROM `product_details` AS d INNER JOIN products AS p ON d.products_id = p.products_id WHERE d.branch_id = '$branch_id' AND d.type='1' AND d.status='1' AND p.status = 1")->row()->total;
        $traslado = $this->db->query("SELECT sum(d.cost * d.amount) as total FROM `product_details` AS d INNER JOIN products AS p ON d.products_id = p.products_id WHERE d.branch_id = '$branch_id' AND d.description LIKE 'Traslado%' AND d.type='0' AND p.status = 1")->row()->total;
        $venta = $this->db->query("SELECT sum(d.cost * d.amount) as total FROM `product_details` AS d INNER JOIN products AS p ON d.products_id = p.products_id WHERE d.branch_id = '$branch_id' AND d.description='Venta' AND d.type='0' AND p.status = 1")->row()->total;
        $devol = $this->db->query("SELECT sum(d.cost * d.amount) as total FROM `product_details` AS d INNER JOIN products AS p ON d.products_id = p.products_id WHERE d.branch_id = '$branch_id' AND d.description='Devolución' AND d.type='3' AND p.status = 1")->row()->total;
        $perd = $this->db->query("SELECT sum(d.cost * d.amount) as total FROM `product_details` AS d INNER JOIN products AS p ON d.products_id = p.products_id WHERE d.branch_id = '$branch_id' AND d.description='Pérdida' AND d.type='4' AND p.status = 1")->row()->total;
        $compra = $this->db->query("SELECT sum(d.cost * d.amount) as total FROM `product_details` AS d INNER JOIN products AS p ON d.products_id = p.products_id WHERE d.branch_id = '$branch_id' AND d.type='2' AND p.status = 1")->row()->total;
        $ingresos = $this->db->query("SELECT sum(d.cost * d.amount) as total FROM `product_details` AS d INNER JOIN products AS p ON d.products_id = p.products_id WHERE d.branch_id = '$branch_id' AND d.type='2' AND d.description='Producto' AND p.status = 1")->row()->total;
        // $traslado = 0;
        $total = (($np+$compra+$ingresos)-$traslado)-($venta + $devol + $perd);
        log_message("error", "NP: $np, Traslado: $traslado, Venta: $venta, Devolucion: $devol, Perdida: $perd, Compra: $compra, Ingresos: $ingresos, Total: $total");
        if ($total < 0) $total = 0;
        return number_format($total,2,'.',',');
    }*/
    
    function total_bodega(){
        $branch_id = '0'; //Branch id Bodega es 0!!!!!!!
        $np = $this->db->query("SELECT sum(cost * amount) as total FROM `product_details` WHERE branch_id = '$branch_id' AND type='1' AND status='1'")->row()->total;
        $salidas = $this->db->query("SELECT sum(cost * amount) as total FROM `product_details` WHERE branch_id = '$branch_id' AND type='0' AND status='1'")->row()->total;
        $devol = $this->db->query("SELECT sum(cost * amount) as total FROM `product_details` WHERE branch_id = '$branch_id' AND description='Devolución' AND type='3' AND status='1'")->row()->total;
        $perd = $this->db->query("SELECT sum(cost * amount) as total FROM `product_details` WHERE branch_id = '$branch_id' AND description='Pérdida' AND type='4' AND status='1'")->row()->total;
        $compra = $this->db->query("SELECT sum(cost * amount) as total FROM `product_details` WHERE branch_id = '$branch_id' AND type='2' AND status='1'")->row()->total;
        $total = ($np+$compra)-($salidas + $devol + $perd);
        return number_format($total,2,'.',',');
    }

    /*function total_inversion(){
        $branch_id = $this->session->userdata('branch_id');
        $np = $this->db->query("SELECT sum(d.cost * d.amount) as total FROM `product_details` AS d INNER JOIN products AS p ON d.products_id = p.products_id WHERE d.branch_id = '$branch_id' AND d.type='1' AND d.status='1' AND p.status = 1")->row()->total;
        $traslado = $this->db->query("SELECT sum(d.cost * d.amount) as total FROM `product_details` AS d INNER JOIN products AS p ON d.products_id = p.products_id WHERE d.branch_id = '$branch_id' AND d.description LIKE 'Traslado%' AND d.type='0' AND p.status = 1")->row()->total;
        $venta = $this->db->query("SELECT sum(d.cost * d.amount) as total FROM `product_details` AS d INNER JOIN products AS p ON d.products_id = p.products_id WHERE d.branch_id = '$branch_id' AND d.description='Venta' AND d.type='0' AND d.status = '1' AND p.status = 1")->row()->total;
        $devol = $this->db->query("SELECT sum(d.cost * d.amount) as total FROM `product_details` AS d INNER JOIN products AS p ON d.products_id = p.products_id WHERE d.branch_id = '$branch_id' AND d.description='Devolución' AND d.type='3' AND p.status = 1")->row()->total;
        $perd = $this->db->query("SELECT sum(d.cost * d.amount) as total FROM `product_details` AS d INNER JOIN products AS p ON d.products_id = p.products_id WHERE d.branch_id = '$branch_id' AND d.description='Pérdida' AND d.type='4' AND p.status = 1")->row()->total;
        $compra = $this->db->query("SELECT sum(d.cost * d.amount) as total FROM `product_details` AS d INNER JOIN products AS p ON d.products_id = p.products_id WHERE d.branch_id = '$branch_id' AND d.type='2' AND d.description='Compra' AND p.status = 1")->row()->total;
        $ingresos = $this->db->query("SELECT sum(d.cost * d.amount) as total FROM `product_details` AS d INNER JOIN products AS p ON d.products_id = p.products_id WHERE d.branch_id = '$branch_id' AND d.type='2' AND d.description='Producto' AND p.status = 1")->row()->total;
        $total_in = (($np+$compra+$ingresos)-$traslado)-($venta  + $devol + $perd);
        
        $branch_id = '0';
        $np = $this->db->query("SELECT sum(d.cost * d.amount) as total FROM `product_details` AS d INNER JOIN products AS p ON d.products_id = p.products_id WHERE d.branch_id = '$branch_id' AND d.type='1' AND d.status='1' AND p.status = 1")->row()->total;
        $traslado = $this->db->query("SELECT sum(d.cost * d.amount) as total FROM `product_details` AS d INNER JOIN products AS p ON d.products_id = p.products_id WHERE d.branch_id = '$branch_id' AND d.description LIKE 'Traslado%' AND d.type='0' AND p.status = 1")->row()->total;
        $venta = $this->db->query("SELECT sum(d.cost * d.amount) as total FROM `product_details` AS d INNER JOIN products AS p ON d.products_id = p.products_id WHERE d.branch_id = '$branch_id' AND d.description='Venta' AND d.type='0' AND p.status = 1")->row()->total;
        $devol = $this->db->query("SELECT sum(d.cost * d.amount) as total FROM `product_details` AS d INNER JOIN products AS p ON d.products_id = p.products_id WHERE d.branch_id = '$branch_id' AND d.description='Devolución' AND d.type='3' AND p.status = 1")->row()->total;
        $perd = $this->db->query("SELECT sum(d.cost * d.amount) as total FROM `product_details` AS d INNER JOIN products AS p ON d.products_id = p.products_id WHERE d.branch_id = '$branch_id' AND d.description='Pérdida' AND d.type='4' AND p.status = 1")->row()->total;
        $compra = $this->db->query("SELECT sum(d.cost * d.amount) as total FROM `product_details` AS d INNER JOIN products AS p ON d.products_id = p.products_id WHERE d.branch_id = '$branch_id' AND d.type='2' AND p.status = 1")->row()->total;
        $ingresos = $this->db->query("SELECT sum(d.cost * d.amount) as total FROM `product_details` AS d INNER JOIN products AS p ON d.products_id = p.products_id WHERE d.branch_id = '$branch_id' AND d.type='2' AND d.description='Producto' AND p.status = 1")->row()->total;
        $total_b = (($np+$compra+$ingresos)-$traslado)-($venta  + $devol + $perd);
        if($total_b < 0) $total_b = 0;
        
        $total = $total_in + $total_b;
        return number_format($total,2,'.',',');
    }*/
    function total_inversion(){
        $branch_id = $this->session->userdata('branch_id');
        
        $np = $this->db->query("SELECT sum(cost * amount) as total FROM `product_details` WHERE branch_id = '$branch_id' AND type='1' AND status='1'")->row()->total;
        $salidas = $this->db->query("SELECT sum(cost * amount) as total FROM `product_details` WHERE branch_id = '$branch_id' AND type='0' AND status='1'")->row()->total;
        $devol = $this->db->query("SELECT sum(cost * amount) as total FROM `product_details` WHERE branch_id = '$branch_id' AND description='Devolución' AND type='3' AND status='1'")->row()->total;
        $perd = $this->db->query("SELECT sum(cost * amount) as total FROM `product_details` WHERE branch_id = '$branch_id' AND description='Pérdida' AND type='4' AND status='1'")->row()->total;
        $compra = $this->db->query("SELECT sum(cost * amount) as total FROM `product_details` WHERE branch_id = '$branch_id' AND type='2' AND status='1'")->row()->total;
        
        $total_in = ($np+$compra)-($salidas  + $devol + $perd);
        
        $branch_id = '0';
        $np = $this->db->query("SELECT sum(cost * amount) as total FROM `product_details` WHERE branch_id = '$branch_id' AND type='1' AND status='1'")->row()->total;
        $salidas = $this->db->query("SELECT sum(cost * amount) as total FROM `product_details` WHERE branch_id = '$branch_id' AND type='0' AND status='1'")->row()->total;
        $devol = $this->db->query("SELECT sum(cost * amount) as total FROM `product_details` WHERE branch_id = '$branch_id' AND description='Devolución' AND type='3' AND status='1'")->row()->total;
        $perd = $this->db->query("SELECT sum(cost * amount) as total FROM `product_details` WHERE branch_id = '$branch_id' AND description='Pérdida' AND type='4' AND status='1'")->row()->total;
        $compra = $this->db->query("SELECT sum(cost * amount) as total FROM `product_details` WHERE branch_id = '$branch_id' AND type='2' AND status='1'")->row()->total;
        $total_b = ($np+$compra)-($salidas  + $devol + $perd);
        
        $total = $total_in + $total_b;
        return number_format($total,2,'.',',');
    }
    
    function total_vendido_por_dia(){
        $branch_id = $this->session->userdata('branch_id');
        $hoy = date('Y-m-d');
        $data = $this->db->get_where('sales', array('date'=>$hoy, 'branch_id'=>$branch_id, 'estado'=>'2' , 'credito' => '0'));
        $cost=0;
        $totall=0;
        foreach($data->result_array() as $row){
                for ($i=0; $i < $row['num_products'] ; $i++){
                    if ($row['products'] != "" || $row['products'] != null) {
                        $pro = json_decode($row['products'],true);
                        }else{
                        $pro = array();
                    }
                    $cost += $pro[$i]['cost']*$pro[$i]['amount'];
                }
                $totall+= $row['total'];
        }
        $total = $totall-$cost; 
        return number_format($total,2,'.',',');
    }
    function total_vendido_por_dia2($dia,$branch_id){
        //$branch_id = 18;
        $hoy = $dia;
        $data = $this->db->get_where('sales', array('date'=>$hoy, 'branch_id'=>$branch_id, 'estado'=>'2' , 'credito' => '0'));
        $cost=0;
        $totall=0;
        foreach($data->result_array() as $row){
                for ($i=0; $i < $row['num_products'] ; $i++){
                    if ($row['products'] != "" || $row['products'] != null) {
                        $pro = json_decode($row['products'],true);
                        }else{
                        $pro = array();
                    }
                    $cost += $pro[$i]['cost']*$pro[$i]['amount'];
                }
                $totall+= $row['total'];
        }
        $total = $totall-$cost; 
        return number_format($total,2,'.',',');
    }
    
        /*function total_transf()
        {
        $branch_id = $this->session->userdata('branch_id');
        $hoy = date('Y-m-d');
        $data = $this->db->get_where('sales', array('date'=>$hoy, 'branch_id'=>$branch_id, 'estado'=>'2' , 'credito' => '0','metodo' => 'Transferencia'));
        $cost=0;
        $totall=0;
        foreach($data->result_array() as $row){
                for ($i=0; $i < $row['num_products'] ; $i++){
                    if ($row['products'] != "" || $row['products'] != null) {
                        $pro = json_decode($row['products'],true);
                        }else{
                        $pro = array();
                    }
                    $cost += $pro[$i]['cost']*$pro[$i]['amount'];
                }
                $totall+= $row['total'];
        }
        //$total = $totall-$cost; 
        return number_format($totall,2,'.',',');
    }*/
    
    function total_transf()
        {
        $branch_id = $this->session->userdata('branch_id');
        $hoy = date('Y-m-d');
        $data = $this->db->get_where('sales', array('date'=>$hoy, 'branch_id'=>$branch_id, 'estado'=>'2' , 'credito' => '0','metodo' => 'Transferencia'));
        $cost=0;
        $totall=0;
        foreach($data->result_array() as $row){
                for ($i=0; $i < $row['num_products'] ; $i++){
                    if ($row['products'] != "" || $row['products'] != null) {
                        $pro = json_decode($row['products'],true);
                        }else{
                        $pro = array();
                    }
                    $cost += $pro[$i]['cost']*$pro[$i]['amount'];
                }
                $totall+= $row['total'];
        }
        //$total = $totall-$cost; 
        return $totall;
    }
    function total_tarjeta()
        {
        $branch_id = $this->session->userdata('branch_id');
        $hoy = date('Y-m-d');
        $data = $this->db->get_where('sales', array('date'=>$hoy, 'branch_id'=>$branch_id, 'estado'=>'2' , 'credito' => '0','metodo' => 'Tarjeta'));
        $cost=0;
        $totall=0;
        foreach($data->result_array() as $row){
                for ($i=0; $i < $row['num_products'] ; $i++){
                    if ($row['products'] != "" || $row['products'] != null) {
                        $pro = json_decode($row['products'],true);
                        }else{
                        $pro = array();
                    }
                    $cost += $pro[$i]['cost']*$pro[$i]['amount'];
                }
                $totall+= $row['total'];
        }
        //$total = $totall-$cost; 
        return $totall;
    }
    
    function total_tarjeta_date($date)
        {
        $branch_id = $this->session->userdata('branch_id');
        $hoy = $date;
        $data = $this->db->get_where('sales', array('date'=>$hoy, 'branch_id'=>$branch_id, 'estado'=>'2' , 'credito' => '0','metodo' => 'Tarjeta'));
        $cost=0;
        $totall=0;
        foreach($data->result_array() as $row){
                for ($i=0; $i < $row['num_products'] ; $i++){
                    if ($row['products'] != "" || $row['products'] != null) {
                        $pro = json_decode($row['products'],true);
                        }else{
                        $pro = array();
                    }
                    $cost += $pro[$i]['cost']*$pro[$i]['amount'];
                }
                $totall+= $row['total'];
        }
        //$total = $totall-$cost; 
        return $totall;
    }

    function total_transf_date($date)
    {
        $branch_id = $this->session->userdata('branch_id');
        $hoy = $date;
        $data = $this->db->get_where('sales', array('date'=>$hoy, 'branch_id'=>$branch_id, 'estado'=>'2' , 'credito' => '0','metodo' => 'Transferencia'));
        $cost=0;
        $totall=0;
        foreach($data->result_array() as $row){
                for ($i=0; $i < $row['num_products'] ; $i++){
                    if ($row['products'] != "" || $row['products'] != null) {
                        $pro = json_decode($row['products'],true);
                        }else{
                        $pro = array();
                    }
                    $cost += $pro[$i]['cost']*$pro[$i]['amount'];
                }
                $totall+= $row['total'];
        }
        //$total = $totall-$cost; 
        return $totall;
    }

        function capital_vendido_hoy()
        {
        $branch_id = $this->session->userdata('branch_id');
        $hoy = date('Y-m-d');
        $data = $this->db->get_where('sales', array('date'=>$hoy, 'branch_id'=>$branch_id, 'estado'=>'2' , 'credito' => '0'));
        $cost=0;
        $totall=0;
        foreach($data->result_array() as $row){
                for ($i=0; $i < $row['num_products'] ; $i++){
                    if ($row['products'] != "" || $row['products'] != null) {
                        $pro = json_decode($row['products'],true);
                        }else{
                        $pro = array();
                    }
                    $cost += $pro[$i]['cost']*$pro[$i]['amount'];
                }
                $totall+= $row['total'];
        }
       // $total = $totall-$cost; 
        return number_format($cost,2,'.',',');
    }
       function capital_vendido_hoy2($dia,$branch_id)
        {
        //$branch_id = 18;
        $hoy = $dia;
        $data = $this->db->get_where('sales', array('date'=>$hoy, 'branch_id'=>$branch_id, 'estado'=>'2' , 'credito' => '0'));
        $cost=0;
        $totall=0;
        foreach($data->result_array() as $row){
                for ($i=0; $i < $row['num_products'] ; $i++){
                    if ($row['products'] != "" || $row['products'] != null) {
                        $pro = json_decode($row['products'],true);
                        }else{
                        $pro = array();
                    }
                    $cost += $pro[$i]['cost']*$pro[$i]['amount'];
                }
                $totall+= $row['total'];
        }
       // $total = $totall-$cost; 
        return number_format($cost,2,'.',',');
    }

    function total_vendido_por_dia_sinFEL(){
        $branch_id = $this->session->userdata('branch_id');
        $hoy = date('Y-m-d');
        $data = $this->db->get_where('sales', array('date'=>$hoy, 'branch_id'=>$branch_id, 'estado'=>'2', 'FEL' => '0' , 'credito' => '0'));
        $cost=0;
        $totall=0;
        foreach($data->result_array() as $row){
                for ($i=0; $i < $row['num_products'] ; $i++){
                    if ($row['products'] != "" || $row['products'] != null) {
                        $pro = json_decode($row['products'],true);
                        }else{
                        $pro = array();
                    }
                    $cost += $pro[$i]['cost'];
                }
                $totall+= $row['total'];
        }
        $total = $totall-$cost; 
        return number_format($total,2,'.',',');
    }
    

    function total_vendido_por_dia_FEL(){
        $branch_id = $this->session->userdata('branch_id');
        $hoy = date('Y-m-d');
        $data = $this->db->get_where('sales', array('date'=>$hoy, 'branch_id'=>$branch_id, 'estado'=>'2', 'FEL' => '1' , 'credito' => '0'));
        $cost=0;
        $totall=0;
        foreach($data->result_array() as $row){
                for ($i=0; $i < $row['num_products'] ; $i++){
                    if ($row['products'] != "" || $row['products'] != null) {
                        $pro = json_decode($row['products'],true);
                        }else{
                        $pro = array();
                    }
                    $cost += $pro[$i]['cost'];
                }
                $totall+= $row['total'];
        }
        $total = $totall-$cost; 
        return number_format($total,2,'.',',');
    }

    function total_vendido_por_semana_sinFEL(){
        $branch_id = $this->session->userdata('branch_id');
        $week = date('W');
        $year = date('Y');
        $data = $this->db->get_where('sales', array('week'=>$week, 'year'=>$year, 'branch_id'=>$branch_id, 'estado'=>'2', 'FEL' => '0' , 'credito' => '0'));
        $cost=0;
        $totall=0;
        foreach($data->result_array() as $row){
                for ($i=0; $i < $row['num_products'] ; $i++){
                    if ($row['products'] != "" || $row['products'] != null) {
                        $pro = json_decode($row['products'],true);
                        }else{
                        $pro = array();
                    }
                    $cost += $pro[$i]['cost'];
                }
                $totall+= $row['total'];
        }
        $total = $totall-$cost; 
        return number_format($total,2,'.',',');
    }

    function total_vendido_por_semana_FEL(){
        $branch_id = $this->session->userdata('branch_id');
        $week = date('W');
        $year = date('Y');
        $data = $this->db->get_where('sales', array('week'=>$week, 'year'=>$year, 'branch_id'=>$branch_id, 'estado'=>'2', 'FEL' => '1' , 'credito' => '0'));
        $cost=0;
        $totall=0;
        foreach($data->result_array() as $row){
                for ($i=0; $i < $row['num_products'] ; $i++){
                    if ($row['products'] != "" || $row['products'] != null) {
                        $pro = json_decode($row['products'],true);
                        }else{
                        $pro = array();
                    }
                    $cost += $pro[$i]['cost'];
                }
                $totall+= $row['total'];
        }
        $total = $totall-$cost; 
        return number_format($total,2,'.',',');
    }

    function total_vendido_por_mes_sinFEL(){
        $branch_id = $this->session->userdata('branch_id');
        $month = date('m');
        $year = date('Y');
        $data = $this->db->get_where('sales', array('month'=>$month, 'year'=>$year, 'branch_id'=>$branch_id, 'estado'=>'2', 'FEL' => '0' , 'credito' => '0'));
        $cost=0;
        $totall=0;
        foreach($data->result_array() as $row){
                for ($i=0; $i < $row['num_products'] ; $i++){
                    if ($row['products'] != "" || $row['products'] != null) {
                        $pro = json_decode($row['products'],true);
                        }else{
                        $pro = array();
                    }
                    $cost += $pro[$i]['cost'];
                }
                $totall+= $row['total'];
        }
        $total = $totall-$cost; 
        return number_format($total,2,'.',',');
    }

    function total_vendido_por_mes_FEL(){
        $branch_id = $this->session->userdata('branch_id');
        $month = date('m');
        $year = date('Y');
        $data = $this->db->get_where('sales', array('month'=>$month, 'year'=>$year, 'branch_id'=>$branch_id, 'estado'=>'2', 'FEL' => '1' , 'credito' => '0'));
        $cost=0;
        $totall=0;
        foreach($data->result_array() as $row){
                for ($i=0; $i < $row['num_products'] ; $i++){
                    if ($row['products'] != "" || $row['products'] != null) {
                        $pro = json_decode($row['products'],true);
                        }else{
                        $pro = array();
                    }
                    $cost += $pro[$i]['cost'];
                }
                $totall+= $row['total'];
        }
        $total = $totall-$cost; 
        return number_format($total,2,'.',',');
    }
    
    function total_vendido_por_semana(){
        $branch_id = $this->session->userdata('branch_id');
        $week = date('W');
        $year = date('Y');
        $data = $this->db->get_where('sales', array('week'=>$week, 'year'=>$year, 'branch_id'=>$branch_id, 'estado'=>'2', 'credito' => '0'));
        $cost=0;
        $totall=0;
        foreach($data->result_array() as $row){
                for ($i=0; $i < $row['num_products'] ; $i++){
                    if ($row['products'] != "" || $row['products'] != null) {
                        $pro = json_decode($row['products'],true);
                        }else{
                        $pro = array();
                    }
                    $cost += $pro[$i]['cost']*$pro[$i]['amount'];
                }
                $totall+= $row['total'];
        }
        $total = $totall-$cost; 
        return number_format($total,2,'.',',');
    }
    
    function total_vendido_por_mes(){
        $branch_id = $this->session->userdata('branch_id');
        $month = date('m');
        $year = date('Y');
        $data = $this->db->get_where('sales', array('month'=>$month, 'year'=>$year, 'branch_id'=>$branch_id, 'estado'=>'2' , 'credito' => '0'));
        $cost=0;
        $totall=0;
        foreach($data->result_array() as $row){
                for ($i=0; $i < $row['num_products'] ; $i++){
                    if ($row['products'] != "" || $row['products'] != null) {
                        $pro = json_decode($row['products'],true);
                        }else{
                        $pro = array();
                    }
                    $cost += $pro[$i]['cost']*$pro[$i]['amount'];
                }
                $totall+= $row['total'];
        }
        $total = $totall-$cost; 
        return number_format($total,2,'.',',');
    }
    function total_vendido_por_mes2($mes, $year, $branch_id){
        //$branch_id = 18;
        $month = $mes;
        // $year = date('Y');
        $data = $this->db->get_where('sales', array('month'=>$month, 'year'=>$year, 'branch_id'=>$branch_id, 'estado'=>'2' , 'credito' => '0'));
        $cost=0;
        $totall=0;
        foreach($data->result_array() as $row){
                for ($i=0; $i < $row['num_products'] ; $i++){
                    if ($row['products'] != "" || $row['products'] != null) {
                        $pro = json_decode($row['products'],true);
                        }else{
                        $pro = array();
                    }
                    $cost += $pro[$i]['cost']*$pro[$i]['amount'];
                }
                $totall+= $row['total'];
        }
        $total = $totall-$cost; 
        return number_format($total,2,'.',',');
    }

    function total_vendido_por_fechas($initial, $final, $branch_id){
        //$branch_id = 18;
        $month = $mes;
        // $year = date('Y');
        $data = $this->db->query("SELECT * FROM sales WHERE DATE(date) >= DATE('$initial') AND DATE(date) <= DATE('$final') AND branch_id = '$branch_id' AND estado = 2 AND credito = 0");
        $cost=0;
        $totall=0;
        foreach($data->result_array() as $row){
                for ($i=0; $i < $row['num_products'] ; $i++){
                    if ($row['products'] != "" || $row['products'] != null) {
                        $pro = json_decode($row['products'],true);
                        }else{
                        $pro = array();
                    }
                    $cost += $pro[$i]['cost']*$pro[$i]['amount'];
                }
                $totall+= $row['total'];
        }
        $total = $totall-$cost; 
        return number_format($total,2,'.',',');
    }

    function total_vendido_sinFEL(){
        $branch_id = $this->session->userdata('branch_id');
        $hoy = date('Y-m-d');
        $total = $this->db->query("SELECT sum(total) as total FROM `sales` WHERE date = '$hoy' AND branch_id = '$branch_id' AND FEL = '0'")->row()->total;
        return number_format($total,2,'.',',');
    }

    function total_vendido_FEL(){
        $branch_id = $this->session->userdata('branch_id');
        $hoy = date('Y-m-d');
        $total = $this->db->query("SELECT sum(total) as total FROM `sales` WHERE date = '$hoy' AND branch_id = '$branch_id' AND FEL = '1'")->row()->total;
        return $total;
    }

    function total_vendido_sinFEL_s(){
        $branch_id = $this->session->userdata('branch_id');
        $week = date('W');
        $year = date('Y');
        $total = $this->db->query("SELECT sum(total) as total FROM `sales` WHERE week = '$week' AND year = '$year'  AND branch_id = '$branch_id' AND FEL = '0'")->row()->total;
        return number_format($total,2,'.',',');
    }

    function total_vendido_FEL_s(){
        $branch_id = $this->session->userdata('branch_id');
        $week = date('W');
        $year = date('Y');
        $total = $this->db->query("SELECT sum(total) as total FROM `sales` WHERE week = '$week' AND year = '$year' AND branch_id = '$branch_id' AND FEL = '1'")->row()->total;
        return number_format($total,2,'.',',');
    }

    function total_vendido_sinFEL_m(){
        $branch_id = $this->session->userdata('branch_id');
        $month = date('m');
        $year = date('Y');
        $total = $this->db->query("SELECT sum(total) as total FROM `sales` WHERE month = '$month' AND year = '$year' AND branch_id = '$branch_id' AND FEL = '0'")->row()->total;
        return number_format($total,2,'.',',');
    }

    function total_vendido_FEL_m(){
        $branch_id = $this->session->userdata('branch_id');
        $month = date('m');
        $year = date('Y');
        $total = $this->db->query("SELECT sum(total) as total FROM `sales` WHERE month = '$month' AND year = '$year' AND branch_id = '$branch_id' AND FEL = '1'")->row()->total;
        return number_format($total,2,'.',',');
    }

    function total_vendido_semana(){
        $branch_id = $this->session->userdata('branch_id');
        $week = date('W');
        $year = date('Y');
        $total = $this->db->query("SELECT sum(total) as total FROM `sales` WHERE  week = '$week' AND year = '$year' AND branch_id = '$branch_id'  AND estado = '2'  AND credito = '0' ")->row()->total;
        return number_format($total,2,'.',',');
    }

    function total_vendido_mes(){
        $branch_id = $this->session->userdata('branch_id');
        $month = date('m');
        $year = date('Y');
        $total = $this->db->query("SELECT sum(total) as total FROM `sales` WHERE  month = '$month' AND year = '$year' AND branch_id = '$branch_id'  AND estado = '2'  AND credito = '0' ")->row()->total;
        return number_format($total,2,'.',',');
    }
    function total_vendido_mes2($mes, $year, $branch_id){
        //$branch_id = 18;
        $month = $mes;
        // $year = date('Y');
        $total = $this->db->query("SELECT sum(total) as total FROM `sales` WHERE  month = '$month' AND year = '$year' AND branch_id = '$branch_id'  AND estado = '2'  AND credito = '0' ")->row()->total;
        return number_format($total,2,'.',',');
    }

    function total_vendido_fechas($initial, $final, $branch_id){
        //$branch_id = 18;
        $total = $this->db->query("SELECT sum(total) as total FROM `sales` WHERE DATE(date) >= DATE('$initial') AND DATE <= DATE('$final') AND branch_id = '$branch_id'  AND estado = '2'  AND credito = '0' ")->row()->total;
        return number_format($total,2,'.',',');
    }

    function total_vendido($initial = '', $final = ''){
        $branch_id = $this->session->userdata('branch_id');
        $hoy = date('Y-m-d');
        $query = "SELECT sum(total) as total FROM `sales` WHERE date = '$hoy' AND branch_id = '$branch_id' AND credito = '0' AND estado = '2'";
        if($initial != '' && $final != '') $query = "SELECT sum(total) as total FROM `sales` WHERE DATE(date) >= DATE('$initial') AND DATE(date) <= DATE('$final') AND branch_id = '$branch_id' AND credito = '0' AND estado = '2'";
        $total = $this->db->query($query)->row()->total;
        return number_format($total,2,'.',',');
    }
    function total_vendido2($dia,$branch_id){
        //$branch_id = 18;
        $hoy = $dia;
        $total = $this->db->query("SELECT sum(total) as total FROM `sales` WHERE date = '$hoy' AND branch_id = '$branch_id' AND credito = '0' AND estado = '2'")->row()->total;
        return number_format($total,2,'.',',');
    }

    function total_egresos($initial = '', $final = ''){
        $branch_id = $this->session->userdata('branch_id');
        $hoy = date('Y-m-d');
        $query = "SELECT sum(amount) as total FROM `expense` where status = '1' AND branch_id = '$branch_id' AND date = '$hoy'";
        if($initial != '' && $final != '') $query = "SELECT sum(amount) as total FROM `expense` where status = '1' AND branch_id = '$branch_id' AND DATE(date) >= DATE('$initial') AND DATE(date) <= DATE('$final')";
        $total = $this->db->query($query)->row()->total;
        return number_format($total,2,'.',',');
    }

    function total_ingresos(){
        $month = date('m');
        $year  = date('Y');
        $total = $this->db->query("SELECT sum(amount) as total FROM `income` where status = '1' AND month = '$month' AND year ='$year' ")->row()->total;
        return $total;
    }

    function total_egresoss(){
        $month = date('m');
        $year  = date('Y');
        $total = $this->db->query("SELECT sum(amount) as total FROM `expense` WHERE status = '1' AND month = '$month' AND year ='$year'")->row()->total;
        return $total;
    }

    function expenses_dates($date_initial, $date_final, $tipo = '')
    {
        $branch_id = $this->session->userdata('branch_id');
        if ($tipo != '') {
            $total = $this->db->query("SELECT sum(amount) as total FROM `expense` WHERE branch_id = '$branch_id' AND status = '1' AND table_reference = '$tipo' AND (date BETWEEN '$date_initial' AND '$date_final')")->row()->total;
        }
        else{
            $total = $this->db->query("SELECT sum(amount) as total FROM `expense` WHERE branch_id = '$branch_id' AND status = '1' AND (table_reference = '' OR table_reference IS NULL) AND (date BETWEEN '$date_initial' AND '$date_final')")->row()->total;
        }
        return $total;
    }

    function total_losses_dates($date_initial, $date_final)
    {
        $branch_id = $this->session->userdata('branch_id');
        $total = $this->db->query("SELECT SUM(loss) AS total FROM losse_returns WHERE status = 1 AND branch_id = '$branch_id' AND (date BETWEEN '$date_initial' AND '$date_final')")->row()->total;
        return $total;
    }

    function ganancia_dates($date_initial, $date_final)
    {
        $branch_id = $this->session->userdata('branch_id');
        $data = $this->db->query("SELECT * FROM sales WHERE branch_id = '$branch_id' AND status = 1 AND (estado = 2 OR estado = 4) AND (date BETWEEN '$date_initial' AND '$date_final')");
        $cost=0;
        $total=0;
        foreach($data->result_array() as $row){
                for ($i=0; $i < $row['num_products'] ; $i++){
                    if ($row['products'] != "" || $row['products'] != null) {
                        $pro = json_decode($row['products'],true);
                        }else{
                        $pro = array();
                    }
                    $cost += $pro[$i]['cost'];
                }
                $total += $row['total'];
        }
        $total = $total-$cost; 
        return $total;
    }

    function total_ingresos_ms(){
        $month = date('m')-1;
        $year  = date('Y');
        $total = $this->db->query("SELECT sum(amount) as total FROM `income` where status = '1' AND month = '$month' AND year ='$year' ")->row()->total;
        return $total;
    }

    function total_egresoss_ms(){
        $month = date('m')-1;
        $year  = date('Y');
        $total = $this->db->query("SELECT sum(amount) as total FROM `expense` WHERE status = '1' AND month = '$month' AND year ='$year'")->row()->total;
        return $total;
    }

    function total_empleados(){
        $total = $this->db->query("SELECT count(type) as total FROM `admin` WHERE type = '2'")->row()->total;
        return $total;
    }

    function total_admins(){
        $total = $this->db->query("SELECT count(type) as total FROM `admin` WHERE type = '1'")->row()->total;
        return $total;
    }

    function total_proveedores(){
        $total = $this->db->query("SELECT count(provider_id) as total FROM `provider` WHERE status = '1'")->row()->total;
        return $total;
    }

    function total_clientes(){
        $total = $this->db->query("SELECT count(client_id) as total FROM `client` WHERE status = '1'")->row()->total;
        return $total;
    }

    function ganancia_dia(){
        $branch_id = $this->session->userdata('branch_id');
        $hoy = date('Y-m-d');
        $total = $this->db->query("SELECT sum(amount) as total FROM `income` WHERE  status ='1' AND date ='$hoy' AND branch_id = '$branch_id'")->row()->total;
        return number_format($total,2,'.',',');
    }


    function ganancia_semana(){
        $semana = date('W');
        $year = date('Y');
        $total = $this->db->query("SELECT sum(amount) as total FROM `income` WHERE  status ='1' AND week ='$semana' AND year = '$year'")->row()->total;
        return number_format($total,2,'.',',');
    }

    function ganancia_mes()
    {
        $mes = date('m');
        $year = date('Y');
        $total = $this->db->query("SELECT sum(amount) as total FROM `income` WHERE  status ='1' AND month ='$mes' AND year = '$year'")->row()->total;
        return number_format($total,2,'.',',');
    }

    function total_anulaciones(){
        $year  = date('Y');
        for ($i=1; $i < 13 ; $i++) { 
            $total = $this->db->query("SELECT count(estado) as total FROM `sales` WHERE estado = '3' AND month = '$i' AND year ='$year' ")->row()->total;
            echo $total.',';
        }
    }

    function total_cambios(){
        $year  = date('Y');
        for ($i=1; $i < 13 ; $i++) { 
            $total = $this->db->query("SELECT count(estado) as total FROM `sales` WHERE estado = '4' AND month = '$i' AND year ='$year' ")->row()->total;
            echo $total.',';
        }
    }

    function total_ventas(){
        $year  = date('Y');
        for ($i=1; $i < 13 ; $i++) { 
            $total = $this->db->query("SELECT count(estado) as total FROM `sales` WHERE estado = '2' AND month = '$i' AND year ='$year' ")->row()->total;
            echo $total.',';
        }
    }

    function total_anulaciones_ms(){
        $month = date('m');
        $year  = date('Y');
        if($month == 1 ){
            $month = 12;
            $year  = date('Y')-1;
        }else{
            $month = date('m')-1;
        }
        $total = $this->db->query("SELECT count(estado) as total FROM `sales` WHERE estado = '3' AND month = '$month' AND year ='$year' ")->row()->total;
        return $total;
    }

    function total_cambios_ms(){
        $month = date('m');
        $year  = date('Y');
        if($month == 1 ){
            $month = 12;
            $year  = date('Y')-1;
        }else{
            $month = date('m')-1;
        }
        $total = $this->db->query("SELECT count(estado) as total FROM `sales` WHERE estado = '4' AND month = '$month' AND year ='$year' ")->row()->total;
        return $total;
    }

    function total_ventas_ms(){
        $month = date('m');
        $year  = date('Y');
        if($month == 1 ){
            $month = 12;
            $year  = date('Y')-1;
        }else{
            $month = date('m')-1;
        }
        $total = $this->db->query("SELECT count(estado) as total FROM `sales` WHERE estado = '2' AND month = '$month' AND year ='$year' ")->row()->total;
        return $total;
    }

    function get_venta_diarias($i){
        $month = date('m');
        $year  = date('Y');
        $total = $this->db->query("SELECT count(sales_id) as total FROM `sales` WHERE estado = '2' AND day ='$i' AND month = '$month' AND year ='$year'")->row()->total;
        return $total;
    }

    function get_venta_mesuales(){
        $hoy = date('m');
        $ingresos = $this->db->query("SELECT sum(amount) as total FROM `income` WHERE  status ='1' AND month ='$hoy'")->row()->total;
        $monto_limite = $this->db->get_where('settings', array('type'=>'meta_mensual'))->row()->description;
        $total  = (100*$ingresos)/$monto_limite;
        if($total > 0){
            return number_format($total,2,'.',',');
        }else{
            return number_format(0,2,'.',',');
        }
    }

    function total_anulaciones_diarias(){
        $hoy   = date('Y-m-d');
        $total = $this->db->query("SELECT sum(total) as total FROM `sales` WHERE estado = '3' AND applied_date = '$hoy'")->row()->total;
        return number_format($total,2,'.',',');
    }

    function total_anulaciones_semanales(){
        $semana = date('W');
        $year   = date('Y');
        $total  = $this->db->query("SELECT sum(total) as total FROM `sales` WHERE estado = '3' AND WEEK(applied_date) = '$semana' AND year ='$year' ")->row()->total;
        return number_format($total,2,'.',',');
    }

    function total_anulaciones_mensuales(){
        $mont  = date('m');
        $year  = date('Y');
        $total = $this->db->query("SELECT sum(total) as total FROM `sales` WHERE estado = '3' AND MONTH(applied_date) = '$mont' AND year ='$year' ")->row()->total;
        return number_format($total,2,'.',',');
    }
    
    function get_anulaciones_diarias($i){
        $total = $this->db->query("SELECT count(estado) as total FROM `sales` WHERE estado = '3' AND DAY(applied_date) ='$i'")->row()->total;
        return $total;
    }

    function meses_anulaciones(){
        for ($i=1; $i < 13 ; $i++) { 
            $total = $this->db->query("SELECT COUNT(sales_id) as total FROM sales WHERE estado = '3' AND MONTH(applied_date) ='$i'");
            echo $total->row()->total.',';
        }
    }

    function total_cambios_diarios(){
        $hoy   = date('Y-m-d');
        $total = $this->db->query("SELECT sum(total) as total FROM `sales` WHERE estado = '4' AND applied_date = '$hoy'")->row()->total;
        return number_format($total,2,'.',',');
    }

    function total_cambios_semanales(){
        $semana = date('W');
        $year   = date('Y');
        $total  = $this->db->query("SELECT sum(total) as total FROM `sales` WHERE estado = '4' AND WEEK(applied_date) = '$semana' AND year ='$year' ")->row()->total;
        return number_format($total,2,'.',',');
    }

    function total_cambios_mensuales(){
        $mont  = date('m');
        $year  = date('Y');
        $total = $this->db->query("SELECT sum(total) as total FROM `sales` WHERE estado = '4' AND MONTH(applied_date) = '$mont' AND year ='$year' ")->row()->total;
        return number_format($total,2,'.',',');
    }
    
    function get_cambios_diarios($i){
        $total = $this->db->query("SELECT count(estado) as total FROM `sales` WHERE estado = '4' AND DAY(applied_date) ='$i'")->row()->total;
        return $total;
    }

    function meses_cambios(){
        for ($i=1; $i < 13 ; $i++) { 
            $total = $this->db->query("SELECT COUNT(sales_id) as total FROM sales WHERE estado = '4' AND MONTH(applied_date) ='$i'");
            echo $total->row()->total.',';
        }
    }
    
    function total_venta_f(){
        $month = date('m');
        $year  = date('Y');
        $total = $this->db->query("SELECT sum(total) as total FROM `sales` WHERE estado = 2 AND month = '$month' AND year ='$year'")->row()->total;
        return number_format($total,2,'.',',');
    }

    function total_efectivo_f(){
        $branch_id = $this->session->userdata('branch_id');
        $month = date('m');
        $year  = date('Y');
        $total = $this->db->query("SELECT sum(total) as total FROM `sales` WHERE estado = 2 AND month = '$month' AND year ='$year' AND metodo = 'Efectivo' AND branch_id = '$branch_id'")->row()->total;
        return number_format($total,2,'.',',');
    }

    function total_transferencia_f(){
        $branch_id = $this->session->userdata('branch_id');
        $month = date('m');
        $year  = date('Y');
        $total = $this->db->query("SELECT sum(total) as total FROM `sales` WHERE estado = 2 AND month = '$month' AND year ='$year' AND metodo = 'Transferencia' AND branch_id = '$branch_id'")->row()->total;
        return number_format($total,2,'.',',');
    }

    function total_cheque_f(){
        $branch_id = $this->session->userdata('branch_id');
        $month = date('m');
        $year  = date('Y');
        $total = $this->db->query("SELECT sum(total) as total FROM `sales` WHERE estado = 2 AND month = '$month' AND year ='$year' AND metodo = 'Cheque' AND branch_id = '$branch_id'")->row()->total;
        return number_format($total,2,'.',',');
    }

    function total_deposito_f(){
        $branch_id = $this->session->userdata('branch_id');
        $month = date('m');
        $year  = date('Y');
        $total = $this->db->query("SELECT sum(total) as total FROM `sales` WHERE estado = 2 AND month = '$month' AND year ='$year' AND metodo = 'Deposito' AND branch_id = '$branch_id'")->row()->total;
        return number_format($total,2,'.',',');
    }

    function total_banco_f($banco){
        $month = date('m');
        $year  = date('Y');
        $branch_id = $this->session->userdata('branch_id');
        $total = $this->db->query("SELECT sum(amount) as total FROM `income` WHERE status = 1 AND month = '$month' AND year ='$year' AND origin = '$banco' AND branch_id = '$branch_id' ")->row()->total;
        return number_format($total,2,'.',',');
    }

    function products_returned_lost($product_details_id)
    {
        return $this->db->query("SELECT SUM(amount) as total FROM `product_details` WHERE activity_ref = '$product_details_id' AND status = 1 AND (type = 3 OR type = 4)")->row()->total;
    }

    function getName($type, $id){
        $name      = $this->db->get_where($type, array($type.'_id'=>$id))->row()->name;
        $last_name = $this->db->get_where($type, array($type.'_id'=>$id))->row()->last_name;
        return $name.' '.$last_name;
    }

    function getSingleName($type, $id){
        $name      = $this->db->get_where($type, array($type.'_id'=>$id))->row()->name;
        return $name;
    }

    function getBranch($ID){
        $name = $this->db->get_where('branch', array('branch_id'=>$ID))->row()->name;
        return $name;
    }

    function getNameSistema(){
        $name =  $this->db->get_where('settings', array('type'=>'name'))->row()->description;
        return $name;
    }

    function top_8_products()
    {
        $productos = $this->db->query("SELECT count(type) as total, products_id FROM `product_details` WHERE type = '0' GROUP BY  products_id ORDER BY total DESC LIMIT 8");
        return $productos;
    }

    function create_sucursal(){
        $data['name']    = $this->input->post('name');
        $data['manager'] = $this->input->post('manager');    
        $data['phone']   = $this->input->post('phone');    
        $data['tel']     = $this->input->post('tel');    
        $data['address'] = trim($this->input->post('address'));    
        $data['email']   = $this->input->post('email');    
        $this->db->insert('branch', $data);
        $id = $this->db->insert_id();
        
        $data2['sucursal'] = serialize($id); 
        $this->db->where('admin_id',$data['manager']);
        $this->db->update('admin',$data2);
        
        
        $data_sucursal = $this->db->get_where('admin', array('admin_id'=>1))->row()->sucursal;
        $sucursales = unserialize($data_sucursal);
            array_push($sucursales, $id);
        $data3['sucursal'] = serialize($sucursales); 
        $this->db->where('admin_id','1');
        $this->db->update('admin',$data3);
        
        
        $message = 'Ha ingresado una nueva sucursal denominada '.$this->input->post('name');
        $this->insert_binnacle($message);
    }

    function update_sucursal($ID){
        $data['name']    = $this->input->post('name');
        $data['manager'] = $this->input->post('manager');    
        $data['phone']   = $this->input->post('phone');    
        $data['tel']     = $this->input->post('tel');    
        $data['address'] = trim($this->input->post('address'));    
        $data['email']   = $this->input->post('email');    
        $this->db->where('branch_id', $ID);
        $this->db->update('branch', $data);

        $message = 'Ha actualizado la sucursal denominada '.$this->input->post('name');
        $this->insert_binnacle($message);
        
        $data_sucursal = $this->db->get_where('admin', array('admin_id'=>$data['manager']))->row()->sucursal;
        $sucursales = unserialize($data_sucursal);
        array_push($sucursales, $ID);
        
        $data2['sucursal'] = serialize($ID); 
        $this->db->where('admin_id',$data['manager']);
        $this->db->update('admin',$data2);

    }

    function delete_sucursal($ID){
        $data['status']    = 0;
        $this->db->where('branch_id', $ID);
        $this->db->update('branch', $data);
        
        $manager = $this->db->get_where('branch', array('branch_id'=>$ID))->row()->manager;
        $data_sucursal = $this->db->get_where('admin', array('admin_id'=>$manager))->row()->sucursal;
        $sucursales = unserialize($data_sucursal);
            if (($branch = array_search($ID, $sucursales)) !== false) {
                    unset($sucursales[$branch]);
            }
        $data2['sucursal'] = serialize($sucursales); 
        $this->db->where('admin_id',$manager);
        $this->db->update('admin',$data2);
        
        $data_sucursal = $this->db->get_where('admin', array('admin_id'=>1))->row()->sucursal;
        $sucursales = unserialize($data_sucursal);
            if (($branch = array_search($ID, $sucursales)) !== false) {
                    unset($sucursales[$branch]);
            }
        $data3['sucursal'] = serialize($sucursales); 
        $this->db->where('admin_id','1');
        $this->db->update('admin',$data3);
        

        $message = 'Ha eliminado la sucursal denominada '.$this->db->get_where('branch', array('branch_id'=>$ID))->row()->name;
        $this->insert_binnacle($message);
    }

    function create_admins(){
        
        $contraseña = $this->getPassword();
        $username = $this->getPin();

        if($_FILES['foto']['tmp_name'] != ''){
                
            $data['img'] = $username.'.jpg';

            move_uploaded_file($_FILES["foto"]["tmp_name"], "uploads/img/". $username.'.jpg');
        }

        $data['name']          = $this->input->post('name');
        $data['last_name']     = $this->input->post('last_name');
        $data['email']         = $this->input->post('email');    
        $data['password']      = sha1($contraseña); 
        $data['username']      = $username;
        $data['type']          = 1;
        $data['phone']         = $this->input->post('phone'); 
        $data['productos']     = 1;
        $data['reportes']      = 1;
        $data['usuarios']      = 1;
        $data['ajustes']       = 1;
        $data['herramientas']  = 1;
        $data['contabilidad']  = 1;
        $data['sucursales']    = 1; 
        $data['cui']           = $this->input->post('cui');
        $data['nit']           = str_replace('-', '', trim((string) $this->input->post('nit')));
        $data['account_number'] = trim((string) $this->input->post('account_number'));
        $data['birthday']      = date("Y-m-d", strtotime($this->input->post('birthday')));    
        $data['salary']        = $this->input->post('salary');    
        $data['address']       = trim($this->input->post('address'));
        $data['hiring']        = date("Y-m-d", strtotime($this->input->post('hiring')));
        $data['sucursal']      = serialize($this->input->post('branch'));
        $data['prueba']        = base64_encode($contraseña);

        $this->db->insert('admin', $data);

        $message = 'Ha creado un nuevo administrador llamado '.$this->input->post('name').' '.$this->input->post('last_name');
        $this->insert_binnacle($message);

        $destino = $this->input->post('email');

        $msg = 'Nuevo mensaje recibido a tráves del sitio web, los datos son los siguientes: <br><br>';
        $msg .= '<b>Nombre:</b> '.$this->input->post('name').''.$this->input->post('last_name')."<br>";
        $msg .= '<b>Correo:</b> '.$this->input->post('email')."<br>";
        $msg .= '<b>Usuario:</b> '.$username."<br>";
        $msg .= '<b>Contraseña:</b> '.$contraseña."<br>";

        require("class.phpmailer.php");
        $emails = $destino;
        $mail = new PHPMailer(); 
        $mail->CharSet = 'UTF-8';
        $mail->IsHTML(true);
        $mail->IsMail();
        $mail->addReplyTo($this->input->post('email'),$this->input->post('name'));
        $mail->Subject = 'Datos de Ingreso';
        $mail->SetFrom('no-reply@msbox.gt', 'Datos de Ingreso');
        $mail->AddAddress($emails);
        $data = array(
            'email_msg' => $msg,
            'asuntico' => 'Datos de Ingreso'
        );
        $mail->Body = $this->load->view('backend/mails/notify.php',$data,TRUE);
        if(!$mail->Send()) {
            echo "Mailer Error: " . $mail->ErrorInfo;
        }

    }

    function update_admins($ID){

        if($_FILES['img']['tmp_name'] != ''){
                
            $data['img'] = $this->input->post('username').'.jpg';

            move_uploaded_file($_FILES["img"]["tmp_name"], "uploads/img/". $this->input->post('username').'.jpg');
        }

        $data['name']          = $this->input->post('name');
        $data['last_name']     = $this->input->post('last_name');
        $data['email']         = $this->input->post('email');    
        $data['phone']         = $this->input->post('phone');
        $data['type']          = $this->input->post('type');    
        $data['nit']           = str_replace('-', '', trim((string) $this->input->post('nit')));
        $data['account_number'] = trim((string) $this->input->post('account_number'));
        $data['salary']        = $this->input->post('salary');    
        $data['address']       = trim($this->input->post('address'));
        $data['gm_id']         = $this->input->post('gm_id');    
        $data['gm_email']      = $this->input->post('gm_email');
        $data['sucursal']      = serialize($this->input->post('branch'));


        $anterior = $this->input->post('password');
        $new      = $this->input->post('new_password');
        $antigua  = $this->db->get_where('admin', array('admin_id'=>$ID))->row()->password;

        if(sha1($anterior) == $antigua){
            if($new!=''){
                $data['password'] = sha1($new);
            }
        }

        
        $this->db->where('admin_id', $ID);
        $this->db->update('admin', $data);

        $message = 'Ha actualizado un administrador llamado '.$this->getName('admin', $ID);
        $this->insert_binnacle($message);

        $message2 = 'Ha modificado tu información.';
        $this->insert_notification($message2, base64_encode('admin/perfil/'), 'perfil', 'Perfil', $ID);
    }
    
    function update_admin_modal($ID){
        if($_FILES['img']['tmp_name'] != ''){
                
            $data['img'] = $this->input->post('username').'.jpg';

            move_uploaded_file($_FILES["img"]["tmp_name"], "uploads/img/". $this->input->post('username').'.jpg');
        }
        
        $data['name']          = $this->input->post('name');
        $data['last_name']     = $this->input->post('last_name');
        $data['email']         = $this->input->post('email');    
        $data['phone']         = $this->input->post('phone'); 
        $data['productos']     = $this->input->post('productos');
        $data['reportes']      = $this->input->post('reportes');
        $data['usuarios']      = $this->input->post('usuarios');
        $data['herramientas']  = $this->input->post('herramientas');
        $data['contabilidad']  = $this->input->post('contabilidad');
        $data['sucursales']    = $this->input->post('sucursales');
        $data['cui']           = $this->input->post('cui');
        $data['nit']           = str_replace('-', '', trim((string) $this->input->post('nit')));
        $data['account_number'] = trim((string) $this->input->post('account_number'));
        $data['birthday']      = date("Y-m-d", strtotime($this->input->post('birthday')));    
        $data['salary']        = $this->input->post('salary');    
        $data['address']       = trim($this->input->post('address'));
        $data['hiring']        = date("Y-m-d", strtotime($this->input->post('hiring')));
        $data['job']           = $this->input->post('job');    
        $data['sucursal']      = serialize($this->input->post('branch'));
        $new_password          = $this->input->post('new_password');
        if($new_password != ''){
            $data['password']  = sha1($new_password);
        }

        $this->db->where('admin_id', $ID);
        $this->db->update('admin', $data);

        $message = 'Ha actualizado un empleado llamado '.$this->getName('admin', $ID);
        $this->insert_binnacle($message);
        
        $message2 = 'Ha modificado tu información.';
        $this->insert_notification($message2, base64_encode('admin/perfil/'), 'perfil', 'Perfil', $ID);
    }

    function update_empleado_profile($ID){

        if($_FILES['img']['tmp_name'] != ''){
                
            $data['img'] = $this->input->post('username').'.jpg';

            move_uploaded_file($_FILES["img"]["tmp_name"], "uploads/img/". $this->input->post('username').'.jpg');
        }
        
        $data['name']          = $this->input->post('name');
        $data['last_name']     = $this->input->post('last_name');
        $data['email']         = $this->input->post('email');    
        $data['phone']         = $this->input->post('phone'); 
        $data['emergency_phone'] = $this->input->post('emergency_phone');
        $data['account_number'] = trim((string) $this->input->post('account_number'));
        $data['bank_reference'] = trim((string) $this->input->post('bank_reference'));
        $data['cui']           = $this->input->post('cui');
        $data['nit']           = str_replace('-', '', trim((string) $this->input->post('nit')));
        $data['birthday']      = $this->parse_date_input($this->input->post('birthday'));    
        $data['salary']        = $this->input->post('salary');  
        $data['bonus']         = $this->input->post('bonus');
        $complemento = $this->input->post('complemento');
        $data['complemento']   = ($complemento === '' || $complemento === null) ? 0 : max(0, (float) $complemento);
        $data['address']       = trim($this->input->post('address'));
        $data['hiring']        = $this->parse_date_input($this->input->post('hiring'));
        $this->ensure_admin_baja_columns();
        $fecha_baja = $this->parse_date_input($this->input->post('fecha_baja'));
        $data['fecha_baja']    = $fecha_baja ? $fecha_baja : null;
        $data['motivo_retiro'] = trim((string) $this->input->post('motivo_retiro'));
        $data['igss_suspendido'] = ($this->input->post('igss_suspendido') == 1) ? 1 : 0;
        $data['job']           = $this->input->post('job');    
        $data['sucursal']      = serialize($this->input->post('branch'));

        $anterior = $this->input->post('password');
        $new      = $this->input->post('new_password');
        $antigua  = $this->db->get_where('admin', array('admin_id'=>$ID))->row()->password;

        if(sha1($anterior) == $antigua){
            if($new!=''){
                $data['password'] = sha1($new);
            }
        }
       
        $this->db->where('admin_id', $ID);
        $this->db->update('admin', $data);

        $message = 'Ha actualizado un empleado llamado '.$this->getName('admin', $ID);
        $this->insert_binnacle($message);
        
        $message2 = 'Ha modificado tu información.';
        $this->insert_notification($message2, base64_encode('admin/perfil/'), 'informacion', 'Perfil', $ID);
    }

    function delete_admins($ID){
        $data['status']    = 0;
        $this->db->where('admin_id', $ID);
        $this->db->update('admin', $data);

        $message = 'Ha eliminado un administrador llamado '.$this->getName('admin', $ID);
        $this->insert_binnacle($message);
    }
    
    function active_admins($ID){
        $data['status']    = 1;
        $this->db->where('admin_id', $ID);
        $this->db->update('admin', $data);
        $message = 'Ha re-activado un administrador llamado '.$this->getName('admin', $ID);
        $this->insert_binnacle($message);
    }

    function create_employee(){
        $contraseña = $this->getPassword();
        $username = $this->getPin();

        if($_FILES['foto']['tmp_name'] != ''){
                
            $data['img'] = $username.'.jpg';

            move_uploaded_file($_FILES["foto"]["tmp_name"], "uploads/img/". $username.'.jpg');
        }
        $salary = $this->input->post('salary');
        if ($salary == "") {
            $salary = 0;
        }
        $bonus = $this->input->post('bonus');
        if ($bonus == "") {
            $bonus = 0;
        }
        $complemento = $this->input->post('complemento');
        if ($complemento == "") {
            $complemento = 0;
        }

        $data['name']          = $this->input->post('name');
        $data['last_name']     = $this->input->post('last_name');
        $data['email']         = $this->input->post('email');    
        $data['password']      = sha1($contraseña); 
        $data['username']      = $username;
        $data['type']          = 2;
        $data['phone']         = $this->input->post('phone'); 
        $data['emergency_phone'] = $this->input->post('emergency_phone');
        $data['sucursal']      = serialize($this->input->post('branch'));
        $data['cui']           = $this->input->post('cui');
        $data['nit']           = str_replace('-', '', trim((string) $this->input->post('nit')));
        $data['account_number'] = trim((string) $this->input->post('account_number'));
        $data['birthday']      = $this->parse_date_input($this->input->post('birthday'));    
        $data['salary']        = $salary;
        $data['bonus']         = $bonus;
        $data['complemento']   = max(0, (float) $complemento);
        $data['address']       = trim($this->input->post('address'));
        $data['hiring']        = $this->parse_date_input($this->input->post('hiring'));
        $data['job']           = $this->input->post('job');
        $data['prueba']        = base64_encode($contraseña);
        $this->db->insert('admin', $data);
        $empleado_id = $this->db->insert_id();

        $message = 'Ha creado un nuevo empleado llamado '.$this->input->post('name').' '.$this->input->post('last_name');
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/perfil_empleado/'.$empleado_id), 'empleados', 'Usuarios');

        $destino = $this->input->post('email');

        $msg = 'Nuevo mensaje recibido a tráves del sitio web, los datos son los siguientes: <br><br>';
        $msg .= '<b>Nombre:</b> '.$this->input->post('name').''.$this->input->post('last_name')."<br>";
        $msg .= '<b>Correo:</b> '.$this->input->post('email')."<br>";
        $msg .= '<b>Usuario:</b> '.$username."<br>";
        $msg .= '<b>Contraseña:</b> '.$contraseña."<br>";

        require("class.phpmailer.php");
        $emails = $destino;
        $mail = new PHPMailer(); 
        $mail->CharSet = 'UTF-8';
        $mail->IsHTML(true);
        $mail->IsMail();
        $mail->addReplyTo($this->input->post('email'),$this->input->post('name'));
        $mail->Subject = 'Datos de Ingreso';
        $mail->SetFrom('admin@depot.com', 'Datos de Ingreso');
        $mail->AddAddress($emails);
        $data = array(
            'email_msg' => $msg,
            'asuntico' => 'Datos de Ingreso'
        );
        $mail->Body = $this->load->view('backend/mails/notify.php',$data,TRUE);
        if(!$mail->Send()) {
            echo "Mailer Error: " . $mail->ErrorInfo;
        }
    }

    function ensure_admin_baja_columns()
    {
        static $checked = false;
        if ($checked) return;
        $checked = true;
        $fields = $this->db->list_fields('admin');
        if (!in_array('fecha_baja', $fields)) {
            $this->db->query("ALTER TABLE `admin` ADD COLUMN `fecha_baja` DATE NULL DEFAULT NULL AFTER `hiring`");
        }
        if (!in_array('motivo_retiro', $fields)) {
            $this->db->query("ALTER TABLE `admin` ADD COLUMN `motivo_retiro` TEXT NULL AFTER `fecha_baja`");
        }
        if (!in_array('igss_suspendido', $fields)) {
            $this->db->query("ALTER TABLE `admin` ADD COLUMN `igss_suspendido` TINYINT(1) NOT NULL DEFAULT 0 AFTER `complemento`");
        }
    }

    function is_employee_igss_suspended($employee)
    {
        if (is_array($employee)) {
            return !empty($employee['igss_suspendido']) && (int)$employee['igss_suspendido'] === 1;
        }
        if (is_object($employee)) {
            return !empty($employee->igss_suspendido) && (int)$employee->igss_suspendido === 1;
        }
        return false;
    }

    function update_employee($ID){
        
        $data['name']          = $this->input->post('name');
        $data['last_name']     = $this->input->post('last_name');
        $data['email']         = $this->input->post('email');    
        $data['phone']         = $this->input->post('phone'); 
        $data['cui']           = $this->input->post('cui');
        $data['nit']           = str_replace('-', '', trim((string) $this->input->post('nit')));
        $data['account_number'] = trim((string) $this->input->post('account_number'));
        $data['birthday']      = $this->parse_date_input($this->input->post('birthday'));    
        $data['salary']        = $this->input->post('salary'); 
        $data['bonus']         = $this->input->post('bonus');   
        $data['address']       = trim($this->input->post('address'));
        $data['hiring']        = $this->parse_date_input($this->input->post('hiring'));
        $this->ensure_admin_baja_columns();
        $fecha_baja = $this->parse_date_input($this->input->post('fecha_baja'));
        $data['fecha_baja']    = $fecha_baja ? $fecha_baja : null;
        $data['motivo_retiro'] = trim((string) $this->input->post('motivo_retiro'));
        $data['job']           = $this->input->post('job');    
        $data['sucursal']      = serialize($this->input->post('branch'));   
        $this->db->where('admin_id', $ID);
        $this->db->update('admin', $data);

        $message = 'Ha actualizado un empleado llamado '.$this->getName('admin', $ID);
        $this->insert_binnacle($message);
    }

    function delete_employee($ID){
        $data['status']    = 0;
        $this->db->where('admin_id', $ID);
        $this->db->update('admin', $data);

        $message = 'Ha eliminado un empleado llamado '.$this->getName('admin', $ID);
        $this->insert_binnacle($message);
    }
    
    function active_employee($ID){
        $data['status']    = 1;
        $this->db->where('admin_id', $ID);
        $this->db->update('admin', $data);
        $message = 'Ha re-activado un empelado llamado '.$this->getName('admin', $ID);
        $this->insert_binnacle($message);
    }

    function send_credentials($ID){

        $destino = $this->db->get_where('admin', array('admin_id'=>$ID))->row()->email;
        $username = $this->db->get_where('admin', array('admin_id'=>$ID))->row()->username;
        $contraseña = $this->db->get_where('admin', array('admin_id'=>$ID))->row()->prueba;


        $msg = 'Nuevo mensaje recibido a tráves del sitio web, los datos son los siguientes: <br><br>';
        $msg .= '<b>Usuario:</b> '.$username."<br>";
        $msg .= '<b>Contraseña:</b> '.base64_decode($contraseña)."<br>";

        require("class.phpmailer.php");
        $emails = $destino;
        $mail = new PHPMailer(); 
        $mail->CharSet = 'UTF-8';
        $mail->IsHTML(true);
        $mail->IsMail();
        $mail->addReplyTo($destino);
        $mail->Subject = 'Credenciales';
        $mail->SetFrom('admin@depot.com', 'Credenciales');
        $mail->AddAddress($emails);
        $data = array(
            'email_msg' => $msg,
            'asuntico' => 'Credenciales'
        );
        $mail->Body = $this->load->view('backend/mails/notify.php',$data,TRUE);
        if(!$mail->Send()) {
            echo "Mailer Error: " . $mail->ErrorInfo;
        }
    }

    function create_rol()
    {
        $data['name']        = $this->input->post('name');
        $data['description'] = trim($this->input->post('description'));

        $usuarios = $this->input->post('usuarios');
        if ($usuarios == 1) {
            $empleados = $this->input->post('empleados');
            if ($empleados == 1) {
                $crear_empleados = $this->input->post('crear_empleados');
                $editar_empleados = $this->input->post('editar_empleados');
                $estado_empleados = $this->input->post('estado_empleados');
                $reportes_empleados = $this->input->post('reportes_empleados');
            }
            else {
                $crear_empleados = 0;
                $editar_empleados = 0;
                $estado_empleados = 0;
                $reportes_empleados = 0;
            }
            $roles = $this->input->post('roles');
            if ($roles == 1) {
                $crear_roles = $this->input->post('crear_roles');
                $editar_roles = $this->input->post('editar_roles');
                $estado_roles = $this->input->post('estado_roles');
                $reportes_roles = $this->input->post('reportes_roles');
            }
            else {
                $crear_roles = 0;
                $editar_roles = 0;
                $estado_roles = 0;
                $reportes_roles = 0;
            }
            $admins = $this->input->post('admins');
            if ($admins == 1) {
                $crear_admins = $this->input->post('crear_admins');
                $editar_admins = $this->input->post('editar_admins');
                $estado_admins = $this->input->post('estado_admins');
                $reportes_admins = $this->input->post('reportes_admins');
            }
            else {
                $crear_admins = 0;
                $editar_admins = 0;
                $estado_admins = 0;
                $reportes_admins = 0;
            }
            $clientes = $this->input->post('clientes');
            if ($clientes == 1) {
                $crear_clientes = $this->input->post('crear_clientes');
                $editar_clientes = $this->input->post('editar_clientes');
                $estado_clientes = $this->input->post('estado_clientes');
                $reportes_clientes = $this->input->post('reportes_clientes');
            }
            else {
                $crear_clientes = 0;
                $editar_clientes = 0;
                $estado_clientes = 0;
                $reportes_clientes = 0;
            }
            $proveedores = $this->input->post('proveedores');
            if ($proveedores == 1) {
                $crear_proveedores = $this->input->post('crear_proveedores');
                $editar_proveedores = $this->input->post('editar_proveedores');
                $estado_proveedores = $this->input->post('estado_proveedores');
                $reportes_proveedores = $this->input->post('reportes_proveedores');
            }
            else {
                $crear_proveedores = 0;
                $editar_proveedores = 0;
                $estado_proveedores = 0;
                $reportes_proveedores = 0;
            }
            $codigos = $this->input->post('codigos');
            if ($codigos == 1) {
                $guardar_codigos = $this->input->post('guardar_codigos');
            }
            else {
                $guardar_codigos = 0;
            }
        }
        else{
            $empleados = 0;
            $crear_empleados = 0;
            $editar_empleados = 0;
            $estado_empleados = 0;
            $reportes_empleados = 0;
            $roles = 0;
            $crear_roles = 0;
            $editar_roles = 0;
            $estado_roles = 0;
            $reportes_roles = 0;
            $admins = 0;
            $crear_admins = 0;
            $editar_admins = 0;
            $estado_admins = 0;
            $reportes_admins = 0;
            $clientes = 0;
            $crear_clientes = 0;
            $editar_clientes = 0;
            $estado_clientes = 0;
            $reportes_clientes = 0;
            $proveedores = 0;
            $crear_proveedores = 0;
            $editar_proveedores = 0;
            $estado_proveedores = 0;
            $reportes_proveedores = 0;
            $codigos = 0;
            $guardar_codigos = 0;
        }
        $productos = $this->input->post('productos');
        if ($productos == 1) {
            $inventario = $this->input->post('inventario');
            if ($inventario == 1) {
                $crear_productos = $this->input->post('crear_productos');
                $editar_productos = $this->input->post('editar_productos');
                $estado_productos = $this->input->post('estado_productos');
                $reportes_productos = $this->input->post('reportes_productos');
                $alertas_productos = $this->input->post('alertas_productos');
                $reportes_alertas = $this->input->post('reportes_alertas');
            }
            else {
                $crear_productos = 0;
                $editar_productos = 0;
                $estado_productos = 0;
                $reportes_productos = 0;
                $alertas_productos = 0;
                $reportes_alertas = 0;
            }
            $traslados = $this->input->post('traslados');
            if ($traslados == 1) {
                $crear_traslados = $this->input->post('crear_traslados');
                $eliminar_traslados = $this->input->post('eliminar_traslados');
                $reportes_traslados = $this->input->post('reportes_traslados');
            }
            else {
                $crear_traslados = 0;
                $eliminar_traslados = 0;
                $reportes_traslados = 0;
            }
            $categorias = $this->input->post('categorias');
            if ($categorias == 1) {
                $crear_categorias = $this->input->post('crear_categorias');
                $editar_categorias = $this->input->post('editar_categorias');
                $eliminar_categorias = $this->input->post('eliminar_categorias');
                $reportes_categorias = $this->input->post('reportes_categorias');
            }
            else {
                $crear_categorias = 0;
                $editar_categorias = 0;
                $eliminar_categorias = 0;
                $reportes_categorias = 0;
            }
            $marcas = $this->input->post('marcas');
            if ($marcas == 1) {
                $crear_marcas = $this->input->post('crear_marcas');
                $editar_marcas = $this->input->post('editar_marcas');
                $eliminar_marcas = $this->input->post('eliminar_marcas');
                $reportes_marcas = $this->input->post('reportes_marcas');
            }
            else {
                $crear_marcas = 0;
                $editar_marcas = 0;
                $eliminar_marcas = 0;
                $reportes_marcas = 0;
            }
        }
        else {
            $inventario = 0;
            $crear_productos = 0;
            $editar_productos = 0;
            $estado_productos = 0;
            $reportes_productos = 0;
            $alertas_productos = 0;
            $reportes_alertas = 0;
            $traslados = 0;
            $crear_traslados = 0;
            $eliminar_traslados = 0;
            $reportes_traslados = 0;
            $categorias = 0;
            $crear_categorias = 0;
            $editar_categorias = 0;
            $eliminar_categorias = 0;
            $reportes_categorias = 0;
            $marcas = 0;
            $crear_marcas = 0;
            $editar_marcas = 0;
            $eliminar_marcas = 0;
            $reportes_marcas = 0;
        }
        $herramientas = $this->input->post('herramientas');
        if ($herramientas == 1) {
            $ventas = $this->input->post('ventas');
            if ($ventas == 1) {
                $ver_ventas = $this->input->post('ver_ventas');
                $crear_ventas = $this->input->post('crear_ventas');
                $eliminar_ventas = $this->input->post('eliminar_ventas');
                $reportes_ventas = $this->input->post('reportes_ventas');
            }
            else {
                $ver_ventas = 0;
                $crear_ventas = 0;
                $eliminar_ventas = 0;
                $reportes_ventas = 0;
            }
            $compras = $this->input->post('compras');
            if ($compras == 1) {
                $ver_compras = $this->input->post('ver_compras');
                $crear_compras = $this->input->post('crear_compras');
                $crear_solicitud = $this->input->post('crear_solicitud');
                $ver_solicitud = $this->input->post('ver_solicitud');
                $completar_solicitud = $this->input->post('completar_solicitud');
                $reportes_compras = $this->input->post('reportes_compras');
            }
            else {
                $ver_compras = 0;
                $crear_compras = 0;
                $crear_solicitud = 0;
                $ver_solicitud = 0;
                $completar_solicitud = 0;
                $reportes_compras = 0;
            }
            $cotizaciones = $this->input->post('cotizaciones');
            if ($cotizaciones == 1) {
                $crear_cotizaciones = $this->input->post('crear_cotizaciones');
                $ver_cotizaciones = $this->input->post('ver_cotizaciones');
                $asignar_cotizaciones = $this->input->post('asignar_cotizaciones');
                $editar_cotizaciones = $this->input->post('editar_cotizaciones');
                $eliminar_cotizaciones = $this->input->post('eliminar_cotizaciones');
                $reportes_cotizaciones = $this->input->post('reportes_cotizaciones');
            }
            else {
                $crear_cotizaciones = 0;
                $ver_cotizaciones = 0;
                $asignar_cotizaciones = 0;
                $editar_cotizaciones = 0;
                $eliminar_cotizaciones = 0;
                $reportes_cotizaciones = 0;
            }
            $creditos = $this->input->post('creditos');
            if ($creditos == 1) {
                $eliminar_creditos = $this->input->post('eliminar_creditos');
                $reportes_creditos = $this->input->post('reportes_creditos');
                $pagos             = $this->input->post('pagos');
                $eliminar_pagos    = $this->input->post('eliminar_pagos');
            }
            else {
                $eliminar_creditos = 0;
                $reportes_creditos = 0;
                $pagos             = 0;
                $eliminar_pagos    = 0;
            }
            $anulaciones = $this->input->post('anulaciones');
            if ($anulaciones == 1) {
                $ver_anulaciones = $this->input->post('ver_anulaciones');
                $crear_anulaciones = $this->input->post('crear_anulaciones');
                $eliminar_anulaciones = $this->input->post('eliminar_anulaciones');
                $reportes_anulaciones = $this->input->post('reportes_anulaciones');
            }
            else {
                $ver_anulaciones = 0;
                $crear_anulaciones = 0;
                $eliminar_anulaciones = 0;
                $reportes_anulaciones = 0;
            }
            $cambios = $this->input->post('cambios');
            if ($cambios == 1) {
                $ver_cambios = $this->input->post('ver_cambios');
                $crear_cambios = $this->input->post('crear_cambios');
                $eliminar_cambios = $this->input->post('eliminar_cambios');
                $reportes_cambios = $this->input->post('reportes_cambios');
            }
            else {
                $ver_cambios = 0;
                $crear_cambios = 0;
                $eliminar_cambios = 0;
                $reportes_cambios = 0;
            }
            $envios = $this->input->post('envios');
            if ($envios == 1) {
                $ver_envios = $this->input->post('ver_envios');
                $registrar_entregas = $this->input->post('registrar_entregas');
                $cancelar_envios = $this->input->post('cancelar_envios');
                $reportes_envios = $this->input->post('reportes_envios');
                $editar_entregas = $this->input->post('editar_entregas');
                $eliminar_entregas = $this->input->post('eliminar_entregas');
            }
            else {
                $ver_envios = 0;
                $registrar_entregas = 0;
                $cancelar_envios = 0;
                $reportes_envios = 0;
                $editar_entregas = 0;
                $eliminar_entregas = 0;
            }
            $transportes = $this->input->post('transportes');
            if ($transportes == 1) {
                $crear_transportes = $this->input->post('crear_transportes');
                $editar_transportes = $this->input->post('editar_transportes');
                $eliminar_transportes = $this->input->post('eliminar_transportes');
                $reportes_transportes = $this->input->post('reportes_transportes');
                $registrar_servicios = $this->input->post('registrar_servicios');
                $reportes_servicios = $this->input->post('reportes_servicios');
            }
            else {
                $crear_transportes = 0;
                $editar_transportes = 0;
                $eliminar_transportes = 0;
                $reportes_transportes = 0;
                $registrar_servicios = 0;
                $reportes_servicios = 0;
            }
        }
        else{
            $ventas = 0;
            $ver_ventas = 0;
            $crear_ventas = 0;
            $eliminar_ventas = 0;
            $reportes_ventas = 0;
            $compras = 0;
            $ver_compras = 0;
            $crear_compras = 0;
            $crear_solicitud = 0;
            $ver_solicitud = 0;
            $completar_solicitud = 0;
            $reportes_compras = 0;
            $cotizaciones = 0;
            $crear_cotizaciones = 0;
            $ver_cotizaciones = 0;
            $asignar_cotizaciones = 0;
            $editar_cotizaciones = 0;
            $eliminar_cotizaciones = 0;
            $reportes_cotizaciones = 0;
            $creditos = 0;
            $eliminar_creditos = 0;
            $reportes_creditos = 0;
            $pagos = 0;
            $eliminar_pagos = 0;
            $anulaciones = 0;
            $ver_anulaciones = 0;
            $crear_anulaciones = 0;
            $eliminar_anulaciones = 0;
            $reportes_anulaciones = 0;
            $cambios = 0;
            $ver_cambios = 0;
            $crear_cambios = 0;
            $eliminar_cambios = 0;
            $reportes_cambios = 0;
            $envios = 0;
            $ver_envios = 0;
            $registrar_entregas = 0;
            $cancelar_envios = 0;
            $reportes_envios = 0;
            $editar_entregas = 0;
            $eliminar_entregas = 0;
            $transportes = 0;
            $crear_transportes = 0;
            $editar_transportes = 0;
            $eliminar_transportes = 0;
            $reportes_transportes = 0;
            $registrar_servicios = 0;
            $reportes_servicios = 0;
        }
        $reportes = $this->input->post('reportes');
        if ($reportes == 1) {
            $graficas_generales = $this->input->post('graficas_generales');
            $graficas_ventas = $this->input->post('graficas_ventas');
            $graficas_compras = $this->input->post('graficas_compras');
            $graficas_anulaciones = $this->input->post('graficas_anulaciones');
            $graficas_cambios = $this->input->post('graficas_cambios');
            $graficas_financiero = $this->input->post('graficas_financiero');
            $actividad_usuarios = $this->input->post('actividad_usuarios');
        }
        else{
            $graficas_generales = 0;
            $graficas_ventas = 0;
            $graficas_compras = 0;
            $graficas_anulaciones = 0;
            $graficas_cambios = 0;
            $graficas_financiero = 0;
            $actividad_usuarios = 0;
        }
        $contabilidad = $this->input->post('contabilidad');
        if ($contabilidad == 1) {
            $ingresos = $this->input->post('ingresos');
            $egresos = $this->input->post('egresos');
            if ($egresos == 1) {
                $ver_egresos = $this->input->post('ver_egresos');
                $crear_egresos = $this->input->post('crear_egresos');
                $editar_egresos = $this->input->post('editar_egresos');
                $reportes_egresos = $this->input->post('reportes_egresos');
            }
            else {
                $ver_egresos = 0;
                $crear_egresos = 0;
                $editar_egresos = 0;
                $reportes_egresos = 0;
            }
            $planillas = $this->input->post('planillas');
            if ($planillas == 1) {
                $pagar_planillas = $this->input->post('pagar_planillas');
                $editar_planillas = $this->input->post('editar_planillas');
                $estado_planillas = $this->input->post('estado_planillas');
                $reportes_planillas = $this->input->post('reportes_planillas');
            }
            else {
                $pagar_planillas = 0;
                $editar_planillas = 0;
                $estado_planillas = 0;
                $reportes_planillas = 0;
            }
            $vacaciones = $this->input->post('vacaciones');
            if ($vacaciones == 1) {
                $crear_vacaciones = $this->input->post('crear_vacaciones');
                $editar_vacaciones = $this->input->post('editar_vacaciones');
                $estado_vacaciones = $this->input->post('estado_vacaciones');
            }
            else {
                $crear_vacaciones = 0;
                $editar_vacaciones = 0;
                $estado_vacaciones = 0;
            }
            $cuentas_bancarias = $this->input->post('cuentas_bancarias');
            if ($cuentas_bancarias == 1) {
                $crear_cuentas = $this->input->post('crear_cuentas');
                $editar_cuentas = $this->input->post('editar_cuentas');
                $transferir_cuentas = $this->input->post('transferir_cuentas');
                $eliminar_cuentas = $this->input->post('eliminar_cuentas');
                $reportes_cuentas = $this->input->post('reportes_cuentas');
            }
            else {
                $crear_cuentas = 0;
                $editar_cuentas = 0;
                $transferir_cuentas = 0;
                $eliminar_cuentas = 0;
                $reportes_cuentas = 0;
            }
            $historial_caja = $this->input->post('historial_caja');
            if ($historial_caja == 1) {
                $registrar_cortes = $this->input->post('registrar_cortes');
                $ver_cortes = $this->input->post('ver_cortes');
            }
            else {
                $registrar_cortes = 0;
                $ver_cortes = 0;
            }
            $historial_fel = $this->input->post('historial_fel');
            if ($historial_fel == 1) {
                $reportes_fel = $this->input->post('reportes_fel');
                $eliminar_fel = $this->input->post('eliminar_fel');
            }
            else {
                $reportes_fel = 0;
                $eliminar_fel = 0;
            }
        }
        else{
            $ingresos = 0;
            $egresos = 0;
            $ver_egresos = 0;
            $crear_egresos = 0;
            $editar_egresos = 0;
            $reportes_egresos = 0;
            $planillas = 0;
            $pagar_planillas = 0;
            $editar_planillas = 0;
            $estado_planillas = 0;
            $reportes_planillas = 0;
            $vacaciones = 0;
            $crear_vacaciones = 0;
            $editar_vacaciones = 0;
            $estado_vacaciones = 0;
            $cuentas_bancarias = 0;
            $crear_cuentas = 0;
            $editar_cuentas = 0;
            $transferir_cuentas = 0;
            $eliminar_cuentas = 0;
            $reportes_cuentas = 0;
            $historial_caja = 0;
            $registrar_cortes = 0;
            $ver_cortes = 0;
            $historial_fel = 0;
            $reportes_fel = 0;
            $eliminar_fel = 0;
        }
        $sucursales = $this->input->post('sucursales');
        if ($sucursales == 1) {
            $crear_sucursales = $this->input->post('crear_sucursales');
            $editar_sucursales = $this->input->post('editar_sucursales');
            $eliminar_sucursales = $this->input->post('eliminar_sucursales');
        }
        else{
            $crear_sucursales = 0;
            $editar_sucursales = 0;
            $eliminar_sucursales = 0;
        }
        $calendario = $this->input->post('calendario');
        if ($calendario == 1) {
            $crear_eventos = $this->input->post('crear_eventos');
            $editar_eventos = $this->input->post('editar_eventos');
        }
        else{
            $crear_eventos = 0;
            $editar_eventos = 0;
        }
        $configuracion = $this->input->post('configuracion');
        if ($configuracion == 1) {
            $editar_configuracion = $this->input->post('editar_configuracion');
        }
        else{
            $editar_configuracion = 0;
        }

        $permisos = array(
            "usuarios" => $usuarios,
            "empleados" => $empleados,
            "crear_empleados" => $crear_empleados,
            "editar_empleados" => $editar_empleados,
            "estado_empleados" => $estado_empleados,
            "reportes_empleados" => $reportes_empleados,
            "roles" => $roles,
            "crear_roles" => $crear_roles,
            "editar_roles" => $editar_roles,
            "estado_roles" => $estado_roles,
            "reportes_roles" => $reportes_roles,
            "admins" => $admins,
            "crear_admins" => $crear_admins,
            "editar_admins" => $editar_admins,
            "estado_admins" => $estado_admins,
            "reportes_admins" => $reportes_admins,
            "clientes" => $clientes,
            "crear_clientes" => $crear_clientes,
            "editar_clientes" => $editar_clientes,
            "estado_clientes" => $estado_clientes,
            "reportes_clientes" => $reportes_clientes,
            "proveedores" => $proveedores,
            "crear_proveedores" => $crear_proveedores,
            "editar_proveedores" => $editar_proveedores,
            "estado_proveedores" => $estado_proveedores,
            "reportes_proveedores" => $reportes_proveedores,
            "codigos" => $codigos,
            "guardar_codigos" => $guardar_codigos,
            "productos" => $productos,
            "inventario" => $inventario,
            "crear_productos" => $crear_productos,
            "editar_productos" => $editar_productos,
            "estado_productos" => $estado_productos,
            "reportes_productos" => $reportes_productos,
            "alertas_productos" => $alertas_productos,
            "reportes_alertas" => $reportes_alertas,
            "traslados" => $traslados,
            "crear_traslados" => $crear_traslados,
            "eliminar_traslados" => $eliminar_traslados,
            "reportes_traslados" => $reportes_traslados,
            "categorias" => $categorias,
            "crear_categorias" => $crear_categorias,
            "editar_categorias" => $editar_categorias,
            "eliminar_categorias" => $eliminar_categorias,
            "reportes_categorias" => $reportes_categorias,
            "marcas" => $marcas,
            "crear_marcas" => $crear_marcas,
            "editar_marcas" => $editar_marcas,
            "eliminar_marcas" => $eliminar_marcas,
            "reportes_marcas" => $reportes_marcas,
            "herramientas" => $herramientas,
            "ventas" => $ventas,
            "ver_ventas" => $ver_ventas,
            "crear_ventas" => $crear_ventas,
            "eliminar_ventas" => $eliminar_ventas,
            "reportes_ventas" => $reportes_ventas,
            "compras" => $compras,
            "ver_compras" => $ver_compras,
            "crear_compras" => $crear_compras,
            "crear_solicitud" => $crear_solicitud,
            "ver_solicitud" => $ver_solicitud,
            "completar_solicitud" => $completar_solicitud,
            "reportes_compras" => $reportes_compras,
            "cotizaciones" => $cotizaciones,
            "crear_cotizaciones" => $crear_cotizaciones,
            "ver_cotizaciones" => $ver_cotizaciones,
            "asignar_cotizaciones" => $asignar_cotizaciones,
            "editar_cotizaciones" => $editar_cotizaciones,
            "eliminar_cotizaciones" => $eliminar_cotizaciones,
            "reportes_cotizaciones" => $reportes_cotizaciones,
            "creditos" => $creditos,
            "eliminar_creditos" => $eliminar_creditos,
            "reportes_creditos" => $reportes_creditos,
            "pagos" => $pagos,
            "eliminar_pagos" => $eliminar_pagos,
            "anulaciones" => $anulaciones,
            "ver_anulaciones" => $ver_anulaciones,
            "crear_anulaciones" => $crear_anulaciones,
            "eliminar_anulaciones" => $eliminar_anulaciones,
            "reportes_anulaciones" => $reportes_anulaciones,
            "cambios" => $cambios,
            "ver_cambios" => $ver_cambios,
            "crear_cambios" => $crear_cambios,
            "eliminar_cambios" => $eliminar_cambios,
            "reportes_cambios" => $reportes_cambios,
            "envios" => $envios,
            "ver_envios" => $ver_envios,
            "registrar_entregas" => $registrar_entregas,
            "cancelar_envios" => $cancelar_envios,
            "reportes_envios" => $reportes_envios,
            "editar_entregas" => $editar_entregas,
            "eliminar_entregas" => $eliminar_entregas,
            "transportes" => $transportes,
            "crear_transportes" => $crear_transportes,
            "editar_transportes" => $editar_transportes,
            "eliminar_transportes" => $eliminar_transportes,
            "reportes_transportes" => $reportes_transportes,
            "registrar_servicios" => $registrar_servicios,
            "reportes_servicios" => $reportes_servicios,
            "reportes" => $reportes,
            "graficas_generales" => $graficas_generales,
            "graficas_ventas" => $graficas_ventas,
            "graficas_compras" => $graficas_compras,
            "graficas_anulaciones" => $graficas_anulaciones,
            "graficas_cambios" => $graficas_cambios,
            "graficas_financiero" => $graficas_financiero,
            "actividad_usuarios" => $actividad_usuarios,
            "contabilidad" => $contabilidad,
            "ingresos" => $ingresos,
            "egresos" => $egresos,
            "ver_egresos" => $ver_egresos,
            "crear_egresos" => $crear_egresos,
            "editar_egresos" => $editar_egresos,
            "reportes_egresos" => $reportes_egresos,
            "planillas" => $planillas,
            "pagar_planillas" => $pagar_planillas,
            "editar_planillas" => $editar_planillas,
            "estado_planillas" => $estado_planillas,
            "reportes_planillas" => $reportes_planillas,
            "vacaciones" => $vacaciones,
            "crear_vacaciones" => $crear_vacaciones,
            "editar_vacaciones" => $editar_vacaciones,
            "estado_vacaciones" => $estado_vacaciones,
            "cuentas_bancarias" => $cuentas_bancarias,
            "crear_cuentas" => $crear_cuentas,
            "editar_cuentas" => $editar_cuentas,
            "transferir_cuentas" => $transferir_cuentas,
            "eliminar_cuentas" => $eliminar_cuentas,
            "reportes_cuentas" => $reportes_cuentas,
            "historial_caja" => $historial_caja,
            "registrar_cortes" => $registrar_cortes,
            "ver_cortes" => $ver_cortes,
            "historial_fel" => $historial_fel,
            "reportes_fel" => $reportes_fel,
            "eliminar_fel" => $eliminar_fel,
            "sucursales" => $sucursales,
            "crear_sucursales" => $crear_sucursales,
            "editar_sucursales" => $editar_sucursales,
            "eliminar_sucursales" => $eliminar_sucursales,
            "calendario" => $calendario,
            "crear_eventos" => $crear_eventos,
            "editar_eventos" => $editar_eventos,
            "configuracion" => $configuracion,
            "editar_configuracion" => $editar_configuracion
        );

        $data['permissions'] = serialize($permisos);

        $data['status']      = 1;
        $this->db->insert('job', $data);
        
        $message = 'Ha creado un nuevo rol con nombre: '.$this->input->post('name');
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/roles/'), 'roles', 'Roles');
    }

    function update_rol($ID)
    {
        $data['name']        = $this->input->post('name');
        $data['description'] = trim($this->input->post('description'));

        $usuarios = $this->input->post('usuarios');
        if ($usuarios == 1) {
            $empleados = $this->input->post('empleados');
            if ($empleados == 1) {
                $crear_empleados = $this->input->post('crear_empleados');
                $editar_empleados = $this->input->post('editar_empleados');
                $estado_empleados = $this->input->post('estado_empleados');
                $reportes_empleados = $this->input->post('reportes_empleados');
            }
            else {
                $crear_empleados = 0;
                $editar_empleados = 0;
                $estado_empleados = 0;
                $reportes_empleados = 0;
            }
            $roles = $this->input->post('roles');
            if ($roles == 1) {
                $crear_roles = $this->input->post('crear_roles');
                $editar_roles = $this->input->post('editar_roles');
                $estado_roles = $this->input->post('estado_roles');
                $reportes_roles = $this->input->post('reportes_roles');
            }
            else {
                $crear_roles = 0;
                $editar_roles = 0;
                $estado_roles = 0;
                $reportes_roles = 0;
            }
            $admins = $this->input->post('admins');
            if ($admins == 1) {
                $crear_admins = $this->input->post('crear_admins');
                $editar_admins = $this->input->post('editar_admins');
                $estado_admins = $this->input->post('estado_admins');
                $reportes_admins = $this->input->post('reportes_admins');
            }
            else {
                $crear_admins = 0;
                $editar_admins = 0;
                $estado_admins = 0;
                $reportes_admins = 0;
            }
            $clientes = $this->input->post('clientes');
            if ($clientes == 1) {
                $crear_clientes = $this->input->post('crear_clientes');
                $editar_clientes = $this->input->post('editar_clientes');
                $estado_clientes = $this->input->post('estado_clientes');
                $reportes_clientes = $this->input->post('reportes_clientes');
            }
            else {
                $crear_clientes = 0;
                $editar_clientes = 0;
                $estado_clientes = 0;
                $reportes_clientes = 0;
            }
            $proveedores = $this->input->post('proveedores');
            if ($proveedores == 1) {
                $crear_proveedores = $this->input->post('crear_proveedores');
                $editar_proveedores = $this->input->post('editar_proveedores');
                $estado_proveedores = $this->input->post('estado_proveedores');
                $reportes_proveedores = $this->input->post('reportes_proveedores');
            }
            else {
                $crear_proveedores = 0;
                $editar_proveedores = 0;
                $estado_proveedores = 0;
                $reportes_proveedores = 0;
            }
            $codigos = $this->input->post('codigos');
            if ($codigos == 1) {
                $guardar_codigos = $this->input->post('guardar_codigos');
            }
            else {
                $guardar_codigos = 0;
            }
        }
        else{
            $empleados = 0;
            $crear_empleados = 0;
            $editar_empleados = 0;
            $estado_empleados = 0;
            $reportes_empleados = 0;
            $roles = 0;
            $crear_roles = 0;
            $editar_roles = 0;
            $estado_roles = 0;
            $reportes_roles = 0;
            $admins = 0;
            $crear_admins = 0;
            $editar_admins = 0;
            $estado_admins = 0;
            $reportes_admins = 0;
            $clientes = 0;
            $crear_clientes = 0;
            $editar_clientes = 0;
            $estado_clientes = 0;
            $reportes_clientes = 0;
            $proveedores = 0;
            $crear_proveedores = 0;
            $editar_proveedores = 0;
            $estado_proveedores = 0;
            $reportes_proveedores = 0;
            $codigos = 0;
            $guardar_codigos = 0;
        }
        $productos = $this->input->post('productos');
        if ($productos == 1) {
            $inventario = $this->input->post('inventario');
            if ($inventario == 1) {
                $crear_productos = $this->input->post('crear_productos');
                $editar_productos = $this->input->post('editar_productos');
                $estado_productos = $this->input->post('estado_productos');
                $reportes_productos = $this->input->post('reportes_productos');
                $alertas_productos = $this->input->post('alertas_productos');
                $reportes_alertas = $this->input->post('reportes_alertas');
            }
            else {
                $crear_productos = 0;
                $editar_productos = 0;
                $estado_productos = 0;
                $reportes_productos = 0;
                $alertas_productos = 0;
                $reportes_alertas = 0;
            }
            $traslados = $this->input->post('traslados');
            if ($traslados == 1) {
                $crear_traslados = $this->input->post('crear_traslados');
                $eliminar_traslados = $this->input->post('eliminar_traslados');
                $reportes_traslados = $this->input->post('reportes_traslados');
            }
            else {
                $crear_traslados = 0;
                $eliminar_traslados = 0;
                $reportes_traslados = 0;
            }
            $categorias = $this->input->post('categorias');
            if ($categorias == 1) {
                $crear_categorias = $this->input->post('crear_categorias');
                $editar_categorias = $this->input->post('editar_categorias');
                $eliminar_categorias = $this->input->post('eliminar_categorias');
                $reportes_categorias = $this->input->post('reportes_categorias');
            }
            else {
                $crear_categorias = 0;
                $editar_categorias = 0;
                $eliminar_categorias = 0;
                $reportes_categorias = 0;
            }
            $marcas = $this->input->post('marcas');
            if ($marcas == 1) {
                $crear_marcas = $this->input->post('crear_marcas');
                $editar_marcas = $this->input->post('editar_marcas');
                $eliminar_marcas = $this->input->post('eliminar_marcas');
                $reportes_marcas = $this->input->post('reportes_marcas');
            }
            else {
                $crear_marcas = 0;
                $editar_marcas = 0;
                $eliminar_marcas = 0;
                $reportes_marcas = 0;
            }
        }
        else {
            $inventario = 0;
            $crear_productos = 0;
            $editar_productos = 0;
            $estado_productos = 0;
            $reportes_productos = 0;
            $alertas_productos = 0;
            $reportes_alertas = 0;
            $traslados = 0;
            $crear_traslados = 0;
            $eliminar_traslados = 0;
            $reportes_traslados = 0;
            $categorias = 0;
            $crear_categorias = 0;
            $editar_categorias = 0;
            $eliminar_categorias = 0;
            $reportes_categorias = 0;
            $marcas = 0;
            $crear_marcas = 0;
            $editar_marcas = 0;
            $eliminar_marcas = 0;
            $reportes_marcas = 0;
        }
        $herramientas = $this->input->post('herramientas');
        if ($herramientas == 1) {
            $ventas = $this->input->post('ventas');
            if ($ventas == 1) {
                $ver_ventas = $this->input->post('ver_ventas');
                $crear_ventas = $this->input->post('crear_ventas');
                $eliminar_ventas = $this->input->post('eliminar_ventas');
                $reportes_ventas = $this->input->post('reportes_ventas');
            }
            else {
                $ver_ventas = 0;
                $crear_ventas = 0;
                $eliminar_ventas = 0;
                $reportes_ventas = 0;
            }
            $compras = $this->input->post('compras');
            if ($compras == 1) {
                $ver_compras = $this->input->post('ver_compras');
                $crear_compras = $this->input->post('crear_compras');
                $crear_solicitud = $this->input->post('crear_solicitud');
                $ver_solicitud = $this->input->post('ver_solicitud');
                $completar_solicitud = $this->input->post('completar_solicitud');
                $reportes_compras = $this->input->post('reportes_compras');
            }
            else {
                $ver_compras = 0;
                $crear_compras = 0;
                $crear_solicitud = 0;
                $ver_solicitud = 0;
                $completar_solicitud = 0;
                $reportes_compras = 0;
            }
            $cotizaciones = $this->input->post('cotizaciones');
            if ($cotizaciones == 1) {
                $crear_cotizaciones = $this->input->post('crear_cotizaciones');
                $ver_cotizaciones = $this->input->post('ver_cotizaciones');
                $asignar_cotizaciones = $this->input->post('asignar_cotizaciones');
                $editar_cotizaciones = $this->input->post('editar_cotizaciones');
                $eliminar_cotizaciones = $this->input->post('eliminar_cotizaciones');
                $reportes_cotizaciones = $this->input->post('reportes_cotizaciones');
            }
            else {
                $crear_cotizaciones = 0;
                $ver_cotizaciones = 0;
                $asignar_cotizaciones = 0;
                $editar_cotizaciones = 0;
                $eliminar_cotizaciones = 0;
                $reportes_cotizaciones = 0;
            }
            $creditos = $this->input->post('creditos');
            if ($creditos == 1) {
                $eliminar_creditos = $this->input->post('eliminar_creditos');
                $reportes_creditos = $this->input->post('reportes_creditos');
                $pagos             = $this->input->post('pagos');
                $eliminar_pagos    = $this->input->post('eliminar_pagos');
            }
            else {
                $eliminar_creditos = 0;
                $reportes_creditos = 0;
                $pagos             = 0;
                $eliminar_pagos    = 0;
            }
            $anulaciones = $this->input->post('anulaciones');
            if ($anulaciones == 1) {
                $ver_anulaciones = $this->input->post('ver_anulaciones');
                $crear_anulaciones = $this->input->post('crear_anulaciones');
                $eliminar_anulaciones = $this->input->post('eliminar_anulaciones');
                $reportes_anulaciones = $this->input->post('reportes_anulaciones');
            }
            else {
                $ver_anulaciones = 0;
                $crear_anulaciones = 0;
                $eliminar_anulaciones = 0;
                $reportes_anulaciones = 0;
            }
            $cambios = $this->input->post('cambios');
            if ($cambios == 1) {
                $ver_cambios = $this->input->post('ver_cambios');
                $crear_cambios = $this->input->post('crear_cambios');
                $eliminar_cambios = $this->input->post('eliminar_cambios');
                $reportes_cambios = $this->input->post('reportes_cambios');
            }
            else {
                $ver_cambios = 0;
                $crear_cambios = 0;
                $eliminar_cambios = 0;
                $reportes_cambios = 0;
            }
            $envios = $this->input->post('envios');
            if ($envios == 1) {
                $ver_envios = $this->input->post('ver_envios');
                $registrar_entregas = $this->input->post('registrar_entregas');
                $cancelar_envios = $this->input->post('cancelar_envios');
                $reportes_envios = $this->input->post('reportes_envios');
                $editar_entregas = $this->input->post('editar_entregas');
                $eliminar_entregas = $this->input->post('eliminar_entregas');
            }
            else {
                $ver_envios = 0;
                $registrar_entregas = 0;
                $cancelar_envios = 0;
                $reportes_envios = 0;
                $editar_entregas = 0;
                $eliminar_entregas = 0;
            }
            $transportes = $this->input->post('transportes');
            if ($transportes == 1) {
                $crear_transportes = $this->input->post('crear_transportes');
                $editar_transportes = $this->input->post('editar_transportes');
                $eliminar_transportes = $this->input->post('eliminar_transportes');
                $reportes_transportes = $this->input->post('reportes_transportes');
                $registrar_servicios = $this->input->post('registrar_servicios');
                $reportes_servicios = $this->input->post('reportes_servicios');
            }
            else {
                $crear_transportes = 0;
                $editar_transportes = 0;
                $eliminar_transportes = 0;
                $reportes_transportes = 0;
                $registrar_servicios = 0;
                $reportes_servicios = 0;
            }
        }
        else{
            $ventas = 0;
            $ver_ventas = 0;
            $crear_ventas = 0;
            $eliminar_ventas = 0;
            $reportes_ventas = 0;
            $compras = 0;
            $ver_compras = 0;
            $crear_compras = 0;
            $crear_solicitud = 0;
            $ver_solicitud = 0;
            $completar_solicitud = 0;
            $reportes_compras = 0;
            $cotizaciones = 0;
            $crear_cotizaciones = 0;
            $ver_cotizaciones = 0;
            $asignar_cotizaciones = 0;
            $editar_cotizaciones = 0;
            $eliminar_cotizaciones = 0;
            $reportes_cotizaciones = 0;
            $creditos = 0;
            $eliminar_creditos = 0;
            $reportes_creditos = 0;
            $pagos = 0;
            $eliminar_pagos = 0;
            $anulaciones = 0;
            $ver_anulaciones = 0;
            $crear_anulaciones = 0;
            $eliminar_anulaciones = 0;
            $reportes_anulaciones = 0;
            $cambios = 0;
            $ver_cambios = 0;
            $crear_cambios = 0;
            $eliminar_cambios = 0;
            $reportes_cambios = 0;
            $envios = 0;
            $ver_envios = 0;
            $registrar_entregas = 0;
            $cancelar_envios = 0;
            $reportes_envios = 0;
            $editar_entregas = 0;
            $eliminar_entregas = 0;
            $transportes = 0;
            $crear_transportes = 0;
            $editar_transportes = 0;
            $eliminar_transportes = 0;
            $reportes_transportes = 0;
            $registrar_servicios = 0;
            $reportes_servicios = 0;
        }
        $reportes = $this->input->post('reportes');
        if ($reportes == 1) {
            $graficas_generales = $this->input->post('graficas_generales');
            $graficas_ventas = $this->input->post('graficas_ventas');
            $graficas_compras = $this->input->post('graficas_compras');
            $graficas_anulaciones = $this->input->post('graficas_anulaciones');
            $graficas_cambios = $this->input->post('graficas_cambios');
            $graficas_financiero = $this->input->post('graficas_financiero');
            $actividad_usuarios = $this->input->post('actividad_usuarios');
        }
        else{
            $graficas_generales = 0;
            $graficas_ventas = 0;
            $graficas_compras = 0;
            $graficas_anulaciones = 0;
            $graficas_cambios = 0;
            $graficas_financiero = 0;
            $actividad_usuarios = 0;
        }
        $contabilidad = $this->input->post('contabilidad');
        if ($contabilidad == 1) {
            $ingresos = $this->input->post('ingresos');
            $egresos = $this->input->post('egresos');
            if ($egresos == 1) {
                $ver_egresos = $this->input->post('ver_egresos');
                $crear_egresos = $this->input->post('crear_egresos');
                $editar_egresos = $this->input->post('editar_egresos');
                $reportes_egresos = $this->input->post('reportes_egresos');
            }
            else {
                $ver_egresos = 0;
                $crear_egresos = 0;
                $editar_egresos = 0;
                $reportes_egresos = 0;
            }
            $planillas = $this->input->post('planillas');
            if ($planillas == 1) {
                $pagar_planillas = $this->input->post('pagar_planillas');
                $editar_planillas = $this->input->post('editar_planillas');
                $estado_planillas = $this->input->post('estado_planillas');
                $reportes_planillas = $this->input->post('reportes_planillas');
            }
            else {
                $pagar_planillas = 0;
                $editar_planillas = 0;
                $estado_planillas = 0;
                $reportes_planillas = 0;
            }
            $vacaciones = $this->input->post('vacaciones');
            if ($vacaciones == 1) {
                $crear_vacaciones = $this->input->post('crear_vacaciones');
                $editar_vacaciones = $this->input->post('editar_vacaciones');
                $estado_vacaciones = $this->input->post('estado_vacaciones');
            }
            else {
                $crear_vacaciones = 0;
                $editar_vacaciones = 0;
                $estado_vacaciones = 0;
            }
            $cuentas_bancarias = $this->input->post('cuentas_bancarias');
            if ($cuentas_bancarias == 1) {
                $crear_cuentas = $this->input->post('crear_cuentas');
                $editar_cuentas = $this->input->post('editar_cuentas');
                $transferir_cuentas = $this->input->post('transferir_cuentas');
                $eliminar_cuentas = $this->input->post('eliminar_cuentas');
                $reportes_cuentas = $this->input->post('reportes_cuentas');
            }
            else {
                $crear_cuentas = 0;
                $editar_cuentas = 0;
                $transferir_cuentas = 0;
                $eliminar_cuentas = 0;
                $reportes_cuentas = 0;
            }
            $historial_caja = $this->input->post('historial_caja');
            if ($historial_caja == 1) {
                $registrar_cortes = $this->input->post('registrar_cortes');
                $ver_cortes = $this->input->post('ver_cortes');
            }
            else {
                $registrar_cortes = 0;
                $ver_cortes = 0;
            }
            $historial_fel = $this->input->post('historial_fel');
            if ($historial_fel == 1) {
                $reportes_fel = $this->input->post('reportes_fel');
                $eliminar_fel = $this->input->post('eliminar_fel');
            }
            else {
                $reportes_fel = 0;
                $eliminar_fel = 0;
            }
        }
        else{
            $ingresos = 0;
            $egresos = 0;
            $ver_egresos = 0;
            $crear_egresos = 0;
            $editar_egresos = 0;
            $reportes_egresos = 0;
            $planillas = 0;
            $pagar_planillas = 0;
            $editar_planillas = 0;
            $estado_planillas = 0;
            $reportes_planillas = 0;
            $vacaciones = 0;
            $crear_vacaciones = 0;
            $editar_vacaciones = 0;
            $estado_vacaciones = 0;
            $cuentas_bancarias = 0;
            $crear_cuentas = 0;
            $editar_cuentas = 0;
            $transferir_cuentas = 0;
            $eliminar_cuentas = 0;
            $reportes_cuentas = 0;
            $historial_caja = 0;
            $registrar_cortes = 0;
            $ver_cortes = 0;
            $historial_fel = 0;
            $reportes_fel = 0;
            $eliminar_fel = 0;
        }
        $sucursales = $this->input->post('sucursales');
        if ($sucursales == 1) {
            $crear_sucursales = $this->input->post('crear_sucursales');
            $editar_sucursales = $this->input->post('editar_sucursales');
            $eliminar_sucursales = $this->input->post('eliminar_sucursales');
        }
        else{
            $crear_sucursales = 0;
            $editar_sucursales = 0;
            $eliminar_sucursales = 0;
        }
        $calendario = $this->input->post('calendario');
        if ($calendario == 1) {
            $crear_eventos = $this->input->post('crear_eventos');
            $editar_eventos = $this->input->post('editar_eventos');
        }
        else{
            $crear_eventos = 0;
            $editar_eventos = 0;
        }
        $configuracion = $this->input->post('configuracion');
        if ($configuracion == 1) {
            $editar_configuracion = $this->input->post('editar_configuracion');
        }
        else{
            $editar_configuracion = 0;
        }

        $permisos = array(
            "usuarios" => $usuarios,
            "empleados" => $empleados,
            "crear_empleados" => $crear_empleados,
            "editar_empleados" => $editar_empleados,
            "estado_empleados" => $estado_empleados,
            "reportes_empleados" => $reportes_empleados,
            "roles" => $roles,
            "crear_roles" => $crear_roles,
            "editar_roles" => $editar_roles,
            "estado_roles" => $estado_roles,
            "reportes_roles" => $reportes_roles,
            "admins" => $admins,
            "crear_admins" => $crear_admins,
            "editar_admins" => $editar_admins,
            "estado_admins" => $estado_admins,
            "reportes_admins" => $reportes_admins,
            "clientes" => $clientes,
            "crear_clientes" => $crear_clientes,
            "editar_clientes" => $editar_clientes,
            "estado_clientes" => $estado_clientes,
            "reportes_clientes" => $reportes_clientes,
            "proveedores" => $proveedores,
            "crear_proveedores" => $crear_proveedores,
            "editar_proveedores" => $editar_proveedores,
            "estado_proveedores" => $estado_proveedores,
            "reportes_proveedores" => $reportes_proveedores,
            "codigos" => $codigos,
            "guardar_codigos" => $guardar_codigos,
            "productos" => $productos,
            "inventario" => $inventario,
            "crear_productos" => $crear_productos,
            "editar_productos" => $editar_productos,
            "estado_productos" => $estado_productos,
            "reportes_productos" => $reportes_productos,
            "alertas_productos" => $alertas_productos,
            "reportes_alertas" => $reportes_alertas,
            "traslados" => $traslados,
            "crear_traslados" => $crear_traslados,
            "eliminar_traslados" => $eliminar_traslados,
            "reportes_traslados" => $reportes_traslados,
            "categorias" => $categorias,
            "crear_categorias" => $crear_categorias,
            "editar_categorias" => $editar_categorias,
            "eliminar_categorias" => $eliminar_categorias,
            "reportes_categorias" => $reportes_categorias,
            "marcas" => $marcas,
            "crear_marcas" => $crear_marcas,
            "editar_marcas" => $editar_marcas,
            "eliminar_marcas" => $eliminar_marcas,
            "reportes_marcas" => $reportes_marcas,
            "herramientas" => $herramientas,
            "ventas" => $ventas,
            "ver_ventas" => $ver_ventas,
            "crear_ventas" => $crear_ventas,
            "eliminar_ventas" => $eliminar_ventas,
            "reportes_ventas" => $reportes_ventas,
            "compras" => $compras,
            "ver_compras" => $ver_compras,
            "crear_compras" => $crear_compras,
            "crear_solicitud" => $crear_solicitud,
            "ver_solicitud" => $ver_solicitud,
            "completar_solicitud" => $completar_solicitud,
            "reportes_compras" => $reportes_compras,
            "cotizaciones" => $cotizaciones,
            "crear_cotizaciones" => $crear_cotizaciones,
            "ver_cotizaciones" => $ver_cotizaciones,
            "asignar_cotizaciones" => $asignar_cotizaciones,
            "editar_cotizaciones" => $editar_cotizaciones,
            "eliminar_cotizaciones" => $eliminar_cotizaciones,
            "reportes_cotizaciones" => $reportes_cotizaciones,
            "creditos" => $creditos,
            "eliminar_creditos" => $eliminar_creditos,
            "reportes_creditos" => $reportes_creditos,
            "pagos" => $pagos,
            "eliminar_pagos" => $eliminar_pagos,
            "anulaciones" => $anulaciones,
            "ver_anulaciones" => $ver_anulaciones,
            "crear_anulaciones" => $crear_anulaciones,
            "eliminar_anulaciones" => $eliminar_anulaciones,
            "reportes_anulaciones" => $reportes_anulaciones,
            "cambios" => $cambios,
            "ver_cambios" => $ver_cambios,
            "crear_cambios" => $crear_cambios,
            "eliminar_cambios" => $eliminar_cambios,
            "reportes_cambios" => $reportes_cambios,
            "envios" => $envios,
            "ver_envios" => $ver_envios,
            "registrar_entregas" => $registrar_entregas,
            "cancelar_envios" => $cancelar_envios,
            "reportes_envios" => $reportes_envios,
            "editar_entregas" => $editar_entregas,
            "eliminar_entregas" => $eliminar_entregas,
            "transportes" => $transportes,
            "crear_transportes" => $crear_transportes,
            "editar_transportes" => $editar_transportes,
            "eliminar_transportes" => $eliminar_transportes,
            "reportes_transportes" => $reportes_transportes,
            "registrar_servicios" => $registrar_servicios,
            "reportes_servicios" => $reportes_servicios,
            "reportes" => $reportes,
            "graficas_generales" => $graficas_generales,
            "graficas_ventas" => $graficas_ventas,
            "graficas_compras" => $graficas_compras,
            "graficas_anulaciones" => $graficas_anulaciones,
            "graficas_cambios" => $graficas_cambios,
            "graficas_financiero" => $graficas_financiero,
            "actividad_usuarios" => $actividad_usuarios,
            "contabilidad" => $contabilidad,
            "ingresos" => $ingresos,
            "egresos" => $egresos,
            "ver_egresos" => $ver_egresos,
            "crear_egresos" => $crear_egresos,
            "editar_egresos" => $editar_egresos,
            "reportes_egresos" => $reportes_egresos,
            "planillas" => $planillas,
            "pagar_planillas" => $pagar_planillas,
            "editar_planillas" => $editar_planillas,
            "estado_planillas" => $estado_planillas,
            "reportes_planillas" => $reportes_planillas,
            "vacaciones" => $vacaciones,
            "crear_vacaciones" => $crear_vacaciones,
            "editar_vacaciones" => $editar_vacaciones,
            "estado_vacaciones" => $estado_vacaciones,
            "cuentas_bancarias" => $cuentas_bancarias,
            "crear_cuentas" => $crear_cuentas,
            "editar_cuentas" => $editar_cuentas,
            "transferir_cuentas" => $transferir_cuentas,
            "eliminar_cuentas" => $eliminar_cuentas,
            "reportes_cuentas" => $reportes_cuentas,
            "historial_caja" => $historial_caja,
            "registrar_cortes" => $registrar_cortes,
            "ver_cortes" => $ver_cortes,
            "historial_fel" => $historial_fel,
            "reportes_fel" => $reportes_fel,
            "eliminar_fel" => $eliminar_fel,
            "sucursales" => $sucursales,
            "crear_sucursales" => $crear_sucursales,
            "editar_sucursales" => $editar_sucursales,
            "eliminar_sucursales" => $eliminar_sucursales,
            "calendario" => $calendario,
            "crear_eventos" => $crear_eventos,
            "editar_eventos" => $editar_eventos,
            "configuracion" => $configuracion,
            "editar_configuracion" => $editar_configuracion
        );

        $data['permissions'] = serialize($permisos);
        $this->db->where('job_id', $ID);
        $this->db->update('job', $data);
        
        $message = 'Ha actualizado un rol con nombre: '.$this->input->post('name');
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/roles/'), 'roles', 'Roles_update');
    }

    function delete_rol($ID)
    {
        $data['status'] = 0;
        $this->db->where('job_id', $ID);
        $this->db->update('job', $data);
        
        $message = 'Ha desactivado un rol con ID: '.$ID;
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/roles/'), 'roles', 'Roles_delete');
    }

    function active_rol($ID)
    {
        $data['status'] = 1;
        $this->db->where('job_id', $ID);
        $this->db->update('job', $data);
        
        $message = 'Ha activado un rol con ID: '.$ID;
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/roles/'), 'roles', 'Roles_active');
    }

    function get_credits()
    {   
        $branch_id = $this->session->userdata('branch_id');
        $this->db->where('branch_id', $branch_id);
        $this->db->where('status',1);
        $this->db->where('credito',1);
        $this->db->order_by('sales_id','desc');
        return $this->db->get('sales');
    }

    function get_credits_client($client_id)
    {   
        $branch_id = $this->session->userdata('branch_id');
        $this->db->order_by('sales_id','desc');
        return $this->db->get_where('sales', array('branch_id'=>$branch_id, 'credito'=>1 , 'status'=>1, 'client_id'=>$client_id));
    }

    function get_credits_provider($provider_id)
    {
        $this->ensure_shopping_credit_days_columns();
        $branch_id = $this->session->userdata('branch_id');
        $this->db->order_by('shopping_id', 'desc');
        return $this->db->get_where('shopping', array(
            'branch_id' => $branch_id,
            'credito' => 1,
            'status' => 1,
            'provider' => (int)$provider_id
        ));
    }

    function get_sale()
    {   
        $branch_id = $this->session->userdata('branch_id');
        return $this->db->get_where('sales', array('branch_id'=>$branch_id, 'credito'=>0 , 'status'=>1));
    }

    function get_sale_date($initial, $final) {
        $branch_id = $this->session->userdata('branch_id');
        $this->db->where("DATE(date) >= DATE('$initial')", NULL, FALSE);
        $this->db->where("DATE(date) <= DATE('$final')", NULL, FALSE);
        $this->db->where('branch_id',$branch_id);
        $this->db->where('status',1);
        //$this->db->where('credito', 0);
        return $this->db->get('sales');
    }

    function getVentasTraslados($initial, $final, $type = '') {
        $branch_id = $this->session->userdata('branch_id');
        log_message("error", "Type: $type");
        log_message("error", "branch--: $branch_id");
        log_message("error", "inicial--: $initial");
        log_message("error", "final--: $final");
        
        $query = "SELECT d.*, SUM(d.amount) AS total FROM product_details AS d INNER JOIN lotes AS l ON d.code = l.code WHERE DATE(date) >= DATE('$initial') AND DATE(date) <= DATE('$final') AND d.type = 0 AND d.status = 1 AND d.estado = 1 AND d.branch_id = '$branch_id' AND l.chk_factura = 1 GROUP BY d.code, d.products_id, d.products_id_2, d.activity_ref ORDER BY d.date DESC";
        if ($type != '') $query = "SELECT d.*, SUM(d.amount) AS total FROM product_details AS d INNER JOIN lotes AS l ON d.code = l.code WHERE d.description LIKE '%$type%' AND DATE(d.date) >= DATE('$initial') AND DATE(d.date) <= DATE('$final') AND d.type = 0 AND d.status = 1 AND d.estado = 1 AND d.branch_id = '$branch_id' AND l.chk_factura = 1 GROUP BY d.code, d.products_id, d.products_id_2, d.activity_ref ORDER BY d.date DESC";
        
        //$response= $this->db->query($query);
        
        return $response= $this->db->query($query);
    }

    function get_anulations()
    {   
        $branch_id = $this->session->userdata('branch_id');
        return $this->db->get_where('sales', array('branch_id'=>$branch_id, 'credito'=>0 , 'status'=>1,'estado'=>3));
    }

    function get_change()
    {   
        $branch_id = $this->session->userdata('branch_id');
        return $this->db->order_by('sales_id','DESC')->get_where('sales', array('branch_id'=>$branch_id, 'credito'=>0 , 'status'=>1,'estado'=>4));
    }
    
    function get_shippings()
    {   
        $branch_id = $this->session->userdata('branch_id');
        // Incluye contado (estado 2) y crédito (estado 1) con envío pendiente/parcial
        return $this->db->order_by('sales_id','ASC')
            ->where('branch_id', $branch_id)
            ->where('shipping', 1)
            ->where('status', 1)
            ->where_in('estado', array(1, 2))
            ->get('sales');
    }

    function get_deliveries()
    {
        $branch_id = $this->session->userdata('branch_id');
        return $this->db->order_by('delivery_id','DESC')->get_where('delivery', array('branch_id'=>$branch_id));
    }

    function ensure_delivery_items_table()
    {
        static $checked = false;
        if ($checked) return;
        $checked = true;
        if ($this->db->table_exists('delivery_items')) return;
        $this->db->query("CREATE TABLE IF NOT EXISTS `delivery_items` (
            `delivery_items_id` INT(11) NOT NULL AUTO_INCREMENT,
            `delivery_id` INT(11) NOT NULL,
            `delivery_code` VARCHAR(40) NOT NULL,
            `sale_code` VARCHAR(40) NOT NULL,
            `line_index` INT(11) NOT NULL DEFAULT 0,
            `product_id` INT(11) NOT NULL DEFAULT 0,
            `product_name` VARCHAR(255) NULL,
            `amount` DECIMAL(12,2) NOT NULL DEFAULT 0,
            `status` TINYINT(1) NOT NULL DEFAULT 1,
            PRIMARY KEY (`delivery_items_id`),
            KEY `idx_delivery_items_delivery` (`delivery_id`),
            KEY `idx_delivery_items_sale` (`sale_code`),
            KEY `idx_delivery_items_line` (`sale_code`, `line_index`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8");
    }

    /** Cantidades ya asignadas/entregadas por línea de venta (entregas activas). */
    function get_delivered_amounts_by_sale($sale_code)
    {
        $this->ensure_delivery_items_table();
        $delivered = array();
        $sql = "SELECT di.line_index, SUM(di.amount) AS qty
                FROM delivery_items di
                INNER JOIN delivery d ON d.delivery_id = di.delivery_id
                WHERE di.sale_code = ?
                  AND di.status = 1
                  AND d.status = 1
                  AND d.estado IN (1,2)
                GROUP BY di.line_index";
        $rows = $this->db->query($sql, array($sale_code))->result_array();
        foreach ($rows as $r) {
            $delivered[(int)$r['line_index']] = floatval($r['qty']);
        }
        return $delivered;
    }

    /** Productos de la venta con vendido / entregado / restante. */
    function get_sale_shipping_lines($sale_code)
    {
        $sale = $this->db->get_where('sales', array('code' => $sale_code))->row_array();
        $lines = array();
        if (!$sale) return $lines;
        $products = array();
        if (!empty($sale['products'])) {
            $decoded = json_decode($sale['products'], true);
            if (is_array($decoded)) $products = $decoded;
        }
        $delivered_map = $this->get_delivered_amounts_by_sale($sale_code);
        foreach ($products as $i => $p) {
            $product_id = isset($p['product']) ? (int)$p['product'] : 0;
            $sold = isset($p['amount']) ? floatval($p['amount']) : 0;
            $name = '';
            if ($product_id > 0) {
                $pr = $this->db->get_where('products', array('products_id' => $product_id))->row();
                $name = $pr ? $pr->name : ('Producto #'.$product_id);
            }
            $delivered = isset($delivered_map[$i]) ? floatval($delivered_map[$i]) : 0;
            $remaining = max(0, $sold - $delivered);
            $lines[] = array(
                'line_index' => (int)$i,
                'product_id' => $product_id,
                'product_name' => $name,
                'sold' => $sold,
                'delivered' => $delivered,
                'remaining' => $remaining
            );
        }
        return $lines;
    }

    function sale_shipping_remaining_total($sale_code)
    {
        $total = 0;
        foreach ($this->get_sale_shipping_lines($sale_code) as $line) {
            $total += floatval($line['remaining']);
        }
        return $total;
    }

    function sync_sale_shipping_status($sale_code, $address = null)
    {
        $remaining = $this->sale_shipping_remaining_total($sale_code);
        $data = array();
        if ($address !== null && $address !== '') {
            $data['delivery'] = $address;
        }
        // 1 = pendiente/parcial, 2 = completamente entregado
        $data['shipping'] = ($remaining > 0.00001) ? 1 : 2;
        $this->db->where('code', $sale_code);
        $this->db->update('sales', $data);
        return $data['shipping'];
    }

    function get_delivery_items($delivery_id)
    {
        $this->ensure_delivery_items_table();
        return $this->db->order_by('line_index', 'ASC')
            ->get_where('delivery_items', array('delivery_id' => (int)$delivery_id, 'status' => 1))
            ->result_array();
    }

    function count_sale_delivery_trips($sale_code)
    {
        return (int)$this->db->where(array(
            'sale_code' => $sale_code,
            'status' => 1
        ))->where_in('estado', array(1, 2))->count_all_results('delivery');
    }

    /** Flete cobrado por vendedora en la venta (sales.shipping_cost). */
    function sale_freight_total($sale_code)
    {
        $sale = $this->db->get_where('sales', array('code' => $sale_code))->row();
        return $sale ? floatval($sale->shipping_cost) : 0;
    }

    /** Suma de flete ya asignado a viajes/camiones (delivery.cost de viajes activos). */
    function sale_freight_allocated($sale_code)
    {
        $row = $this->db->query(
            "SELECT COALESCE(SUM(cost),0) AS total FROM delivery
             WHERE sale_code = ? AND status = 1 AND estado IN (1,2)",
            array($sale_code)
        )->row();
        return $row ? floatval($row->total) : 0;
    }

    function sale_freight_remaining($sale_code)
    {
        return max(0, $this->sale_freight_total($sale_code) - $this->sale_freight_allocated($sale_code));
    }

    /** Etiqueta de camión/transporte de un viaje. */
    function get_delivery_truck_label($delivery_row)
    {
        if (is_object($delivery_row)) $delivery_row = (array)$delivery_row;
        $service_id = isset($delivery_row['service_transport']) ? (int)$delivery_row['service_transport'] : 0;
        if ($service_id <= 0) return '—';
        $st = $this->db->get_where('service_transport', array('service_transport_id' => $service_id))->row();
        if (!$st) return '—';
        if ((int)$st->type === 2) {
            $co = $this->db->get_where('delivery_company', array('delivery_company_id' => $st->company_id))->row();
            $name = $co ? $co->name : 'Externo';
            if (!empty($st->code)) $name .= ' ('.$st->code.')';
            return $name;
        }
        $tr = $this->db->get_where('transport', array('transport_id' => $st->transport_id))->row();
        if (!$tr) return 'Interno';
        return trim($tr->name.(!empty($tr->license_plate) ? ' - '.$tr->license_plate : ''));
    }

    /**
     * Cierre de entregas: viajes del periodo con factura, tipo pago, camión y flete.
     */
    function get_cierre_entregas($date_initial, $date_final, $branch_id = null)
    {
        if ($branch_id === null) $branch_id = $this->session->userdata('branch_id');
        $date_initial = date('Y-m-d', strtotime($date_initial));
        $date_final = date('Y-m-d', strtotime($date_final));

        $sql = "SELECT d.*,
                       s.code AS sale_code_ref,
                       s.name AS client_name,
                       s.credito,
                       s.metodo,
                       s.total AS sale_total,
                       s.shipping_cost,
                       s.serie_fel,
                       s.factura,
                       s.estado AS sale_estado,
                       s.responsable AS sale_vendedor
                FROM delivery d
                INNER JOIN sales s ON s.code = d.sale_code
                WHERE d.branch_id = ?
                  AND d.status = 1
                  AND d.estado IN (1,2)
                  AND DATE(d.fecha_entrega) >= DATE(?)
                  AND DATE(d.fecha_entrega) <= DATE(?)
                ORDER BY d.fecha_entrega ASC, d.delivery_id ASC";
        $rows = $this->db->query($sql, array((int)$branch_id, $date_initial, $date_final))->result_array();

        $result = array();
        $tot_flete_asignado = 0;
        $tot_extra = 0;
        $por_camion = array();

        foreach ($rows as $r) {
            $items = $this->get_delivery_items($r['delivery_id']);
            $productos = array();
            foreach ($items as $it) {
                $qty = rtrim(rtrim(number_format(floatval($it['amount']), 2, '.', ''), '0'), '.');
                $productos[] = $it['product_name'].' x'.$qty;
            }
            $camion = $this->get_delivery_truck_label($r);
            $tipo = ((int)$r['credito'] === 1) ? 'Crédito' : 'Contado';
            $factura = !empty($r['serie_fel']) ? $r['serie_fel'] : $r['sale_code'];
            $flete = floatval($r['cost']);
            $extra = floatval($r['cost_extra']);
            $tot_flete_asignado += $flete;
            $tot_extra += $extra;

            if (!isset($por_camion[$camion])) {
                $por_camion[$camion] = array('camion' => $camion, 'viajes' => 0, 'flete' => 0, 'extra' => 0, 'total' => 0);
            }
            $por_camion[$camion]['viajes']++;
            $por_camion[$camion]['flete'] += $flete;
            $por_camion[$camion]['extra'] += $extra;
            $por_camion[$camion]['total'] += floatval($r['total']);

            $result[] = array(
                'delivery_id' => $r['delivery_id'],
                'delivery_code' => $r['code'],
                'fecha' => $r['fecha_entrega'],
                'sale_code' => $r['sale_code'],
                'factura' => $factura,
                'tipo_pago' => $tipo,
                'credito' => (int)$r['credito'],
                'cliente' => $r['client_name'],
                'vendedor' => $this->getName('admin', $r['sale_vendedor']),
                'piloto' => $this->getName('admin', $r['responsable_id']),
                'camion' => $camion,
                'productos' => implode(', ', $productos),
                'flete_viaje' => $flete,
                'costo_extra' => $extra,
                'total_viaje' => floatval($r['total']),
                'flete_venta' => floatval($r['shipping_cost']),
                'flete_asignado_venta' => $this->sale_freight_allocated($r['sale_code']),
                'estado_viaje' => ((int)$r['estado'] === 2) ? 'Entregado' : 'En ruta'
            );
        }

        return array(
            'rows' => $result,
            'por_camion' => array_values($por_camion),
            'totales' => array(
                'viajes' => count($result),
                'flete' => $tot_flete_asignado,
                'extra' => $tot_extra,
                'total' => $tot_flete_asignado + $tot_extra
            ),
            'date_initial' => $date_initial,
            'date_final' => $date_final
        );
    }

    function create_sale($code, $user_sale = ''){
        $this->ensure_sales_credit_days_columns();
        $branch_id = $this->session->userdata('branch_id');
        if($this->input->post('ctz')==1){
            $dataCTZ['status'] = 0;
            $this->db->where('code', $code)->update('quotes',$dataCTZ);
        }
        
        if($this->input->post('cui_v')==1) {
            $cui = 1;
        } else {
            $cui = 0;
        }

        $responsable = $this->input->post('responsable_cot');
        $name_res = $this->input->post('name_res');
        
        if ($name_res == '') $name_res = $this->getName('admin',$this->session->userdata('login_user_id'));
        if ($responsable == '') $responsable = $this->session->userdata('login_user_id');
        
        $data['responsable'] = $responsable;
        $data['name_res']    = $name_res;
        $data['branch_id']   = $this->session->userdata('branch_id');
        $data['code']        = $code;
        $data['sala']        = 0;
        $data['cui']        = $cui;
        $data['day']         = date('d');
        $data['week']        = date('W');
        $data['month']       = date('m');
        $data['year']        = date('Y');
        $data['date']        = date('Y-m-d');
        $data['time']        = date('H:i:s');
        
        if ($user_sale != '') {
            $data['user_sale'] = $user_sale;
        }
        
        if($this->input->post('new_client') == '1' ) {
            
            $name  = $this->input->post('name');
            $nm = explode(',',$name);
            $datacl['name']      = $nm[0];
            $datacl['last_name'] = $nm[1];
            $datacl['nit']       = str_replace('-','', $this->input->post('nit'));
            $datacl['phone']     = $this->input->post('phone');
            $datacl['email']     = $this->input->post('email');
            $datacl['address']   = trim($this->input->post('address'));
            $datacl['type']      = $this->input->post('type');
            $datacl['branch_id'] = $this->session->userdata('branch_id');
            $datacl['status']    = 1;
            $datacl['responsable'] = $this->session->userdata('login_user_id');
            $datacl['date'] = date('Y-m-d H:i:s');
            $this->db->insert('client',$datacl);
            $client_id = $this->db->insert_id();

        }else {
            $client_id = $this->input->post('client_id');
        }
        
        $products = $this->input->post('product');
        $amount   = $this->input->post('amount');
        $price    = $this->input->post('price');
        $cost     = $this->input->post('cost');
        $price_my = $this->input->post('price_my');
        $price_farma = $this->input->post('price_farma');
        $price_ferretero = $this->input->post('price_ferretero');
        $discount = $this->input->post('discount');
        $flete    = $this->input->post('flete');
        $sub      = $this->input->post('sub');
        $sub_my   = $this->input->post('sub_my');
        $sub_farma   = $this->input->post('sub_farma');
        $sub_ferretero = $this->input->post('sub_ferretero');
        
        $num_products = sizeof($products);
        $cliente_type = 2;
        if ($client_id > 0) $cliente_type = $this->db->get_where('client',array('client_id'=>$client_id))->row()->type;
        $data['my']   = $cliente_type;
        $producto = array();

        // Validar precio > 0 y no menor al costo según tipo de cliente
        for ($i=0; $i < $num_products ; $i++) {
            $cost_i = isset($cost[$i]) ? floatval($cost[$i]) : 0;
            if ($cliente_type == 1) {
                $sale_price = isset($price_my[$i]) ? floatval($price_my[$i]) : 0;
            } elseif ($cliente_type == 3) {
                $sale_price = isset($price_farma[$i]) ? floatval($price_farma[$i]) : 0;
            } elseif ($cliente_type == 4) {
                $sale_price = isset($price_ferretero[$i]) ? floatval($price_ferretero[$i]) : 0;
            } else {
                $sale_price = isset($price[$i]) ? floatval($price[$i]) : 0;
            }
            if ($sale_price <= 0 || $sale_price < $cost_i) {
                return false;
            }
        }
        
        for ($i=0; $i < $num_products ; $i++) { 
            $producto_indi =  $this->db->get_where('products',array('products_id '=>$products[$i]))->row();
            $iva = 0;
            if (!$producto_indi->iva) $iva = 0;
            else $iva = 1;
            $flete_i = (isset($flete[$i]) && $flete[$i] !== '') ? $flete[$i] : 0;
            $new_producto = array('product'=>$products[$i], 'amount'=>$amount[$i], 'price'=>$price[$i], 'cost'=>$cost[$i], 'price_my'=>$price_my[$i], 'price_farma'=>$price_farma[$i], 'price_ferretero'=>(isset($price_ferretero[$i])?$price_ferretero[$i]:0), 'discount'=>$discount[$i], 'flete'=>$flete_i, 'sub'=>$sub[$i], 'sub_my'=>$sub_my[$i], 'sub_farma'=>$sub_farma[$i], 'sub_ferretero'=>(isset($sub_ferretero[$i])?$sub_ferretero[$i]:0), 'iva'=>$iva);
            array_push($producto, $new_producto);
            
            $products_id_2 = 0; $cost2 = $cost[$i];
            if($producto_indi->presentation == 'Caja') {
                $products_id_2 = $products[$i];
                $id_produ = $producto_indi->id_prod_matriz;
                $amount2  = $amount[$i]*$producto_indi->cnt_prod_matriz;
                if($producto_indi->cnt_prod_matriz > 0) $cost2 = $cost[$i] / $producto_indi->cnt_prod_matriz;
            } else {
                $id_produ = $products[$i];
                $amount2  = $amount[$i];
            }
            
            $lotes = $this->db->order_by('lote_id','ASC')->get_where('lotes',array('id_producto'=>$id_produ,'branch_id'=>0,'existencia >'=>0))->result_array();
            $lote = !empty($lotes) ? $lotes[0] : array('code' => '');
            
      
                
                if($cliente_type==1) {
                    $dat2['price']       = $sub_my[$i];
                }
                if($cliente_type==2) {
                    $dat2['price']       = $sub[$i];
                }
                if($cliente_type==3) {
                    $dat2['price']       = $sub_farma[$i];
                }
                if($cliente_type==4) {
                    $dat2['price']       = isset($sub_ferretero[$i]) ? $sub_ferretero[$i] : 0;
                }
                
                $dat2['date']          = date('Y-m-d');
                $dat2['code']          = isset($lote['code']) ? $lote['code'] : '';
                $dat2['products_id']   = $id_produ;
                $dat2['user_id']       = $this->session->userdata('login_user_id');
                $dat2['type']          = 0;
                // Descuento de stock desde bodega; la venta sigue perteneciendo a la sucursal
                $dat2['branch_id']     = 0;
                $dat2['amount']        = $amount2;
                $dat2['provider']      = $producto_indi->provider; 
                $dat2['cost']          = $cost2;
                $dat2['description']   = "Venta";
                $dat2['activity_ref']  = $code;
                $dat2['products_id_2'] = $products_id_2;
                $dat2['iva']           = $iva;
                $dat2['status']           = 1;            
                $this->db->insert('product_details', $dat2);  
                                                           
            $this->alerta_stock($id_produ);

            $name = $producto_indi->name;
            $message = 'Vendió '.$name.', ID: '.$products[$i].', Venta: '.$code;
            $this->insert_binnacle($message);
        }
        
        $data['num_products'] = $num_products;
        $data['products']     = json_encode($producto);

        $metodo = $this->input->post('metodo');
        $total = $this->input->post('ttl');
        $data['total'] = $total;

        if($metodo == 'Efectivo'){
            $total_pago = $this->input->post('pago') - $this->input->post('change');
            $data['total_pagado'] = $total_pago + $this->db->get_where('sales', array('code'=>$code))->row()->total_pagado;
            $data['cambio'] = $this->input->post('change');
        }elseif($metodo == 'Tarjeta'){
            $data['total_pagado'] =  $total;
            $data['no_documento'] = $this->input->post('voucher');
        }elseif($metodo == 'Transferencia'){
            $data['total_pagado'] =  $total;
            $data['no_documento'] = $this->input->post('trans');
        }elseif($metodo == 'Cheque'){
            $data['total_pagado'] =  $total;
            $data['no_documento'] = $this->input->post('cheque');
        }

        $data['metodo'] = $this->input->post('metodo');
        
        if($this->input->post('credito') !=''){
            $crd = $this->input->post('credito');
        }
        else
        {
            $crd = 0;
        }
        // Crédito activo = 1; venta cobrada = 2
        $data['estado'] = ((int)$crd === 1) ? 1 : 2;
            
        $data['credito']       = $crd;
        $credit_terms = $this->build_sale_credit_terms(((int)$crd === 1), isset($data['date']) ? $data['date'] : date('Y-m-d'));
        $data['dias_credito']  = $credit_terms['dias_credito'];
        $data['date_due']      = $credit_terms['date_due'];
        $data['type']          = $this->input->post('type');
        $data['shipping']      = $this->input->post('shipping');
        $data['shipping_cost'] = $this->input->post('shipping_cost');
        $data['client_id']     = $client_id;
        
        if($this->input->post('name') !=''){
            $data['name']  = $this->input->post('name').$this->input->post('last_name');
        }else{
            $data['name']  = 'Consumidor Final';
        }
        if($this->input->post('nit') != ''){
            $data['nit'] = str_replace('-','', $this->input->post('nit'));
        }else{
            $data['nit'] = 'CF';
        }
        
        $data['phone']         = $this->input->post('phone');
        $data['address']       = trim($this->input->post('address'));
        $data['factura']       = 1;
        $data['delivery']      = trim($this->input->post('delivery'));
        $data['details']       = trim($this->input->post('details'));
        $data['FEL']           = $this->input->post('FEL');
        $data['xml_fel']       = $this->input->post('xml_fel');
        $data['code_fel']      = $this->input->post('code_fel');
        $data['date_fel']      = $this->input->post('date_fel');
        $data['serie_fel']     = $this->input->post('serie_fel');
        $data['numero_fel']    = $this->input->post('numero_fel');
       
        $this->db->insert('sales', $data);
        $sales_id = $this->db->insert_id();
        
        if($this->input->post('credito') == 1 && $this->input->post('pago') != "" && $this->input->post('pago') != 0)
        {
            $datain['date']         = date('Y-m-d');
            $datain['week']         = date('W');
            $datain['month']        = date('m');
            $datain['year']         = date('Y');
            $datain['datetime']     = date('Y-m-d H:i');
            $datain['amount']       = $this->input->post('pago');
            $datain['responsable']  = $this->db->get_where('sales', array('code'=>$code))->row()->responsable;
            $datain['sale_ref']     = $code;
            $datain['origin']       = $this->input->post('metodo');
            $datain['details']      = trim($this->input->post('details'));
            $datain['branch_id']    = $this->session->userdata('branch_id');
            $datain['status']       = 1;
            $this->db->insert('income', $datain);
        }

        if(!$this->input->post('credito'))
        {
            $datain['date']         = date('Y-m-d');
            $datain['week']         = date('W');
            $datain['month']        = date('m');
            $datain['year']         = date('Y');
            $datain['datetime']     = date('Y-m-d H:i');
            $datain['amount']       = $this->input->post('ttl');
            $datain['responsable']  = $this->db->get_where('sales', array('code'=>$code))->row()->responsable;
            $datain['sale_ref']     = $code;
            $datain['origin']       =  $this->input->post('metodo');
            $datain['details']      = trim($this->input->post('details'));
            $datain['branch_id']    = $this->session->userdata('branch_id');
            $datain['status']       = 1;
            $this->db->insert('income', $datain);
        }
        
        $message = 'Ha creado una  venta con código: '.$code;
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/detalles_ventas/'.$code), 'ver_ventas', 'Ventas_update');

        $metodo_venta = $this->input->post('metodo');
        $total_venta = floatval($this->input->post('ttl'));
        if ($this->input->post('credito') == 1) {
            $abono = floatval($this->input->post('pago'));
            if ($abono > 0 && strcasecmp($metodo_venta, 'Efectivo') === 0) {
                $this->registrar_movimiento_caja('ingreso', 'abono_credito', $abono, $code, 'Abono inicial crédito venta '.$code, 'Efectivo');
            } elseif ($abono > 0 && strcasecmp($metodo_venta, 'Tarjeta') === 0) {
                $this->registrar_movimiento_caja('info', 'venta_tarjeta', $abono, $code, 'Abono inicial crédito (tarjeta) '.$code, 'Tarjeta');
            } elseif ($abono > 0 && strcasecmp($metodo_venta, 'Transferencia') === 0) {
                $this->registrar_movimiento_caja('info', 'venta_transferencia', $abono, $code, 'Abono inicial crédito (transferencia) '.$code, 'Transferencia');
            }
        } else {
            if (strcasecmp($metodo_venta, 'Efectivo') === 0) {
                $this->registrar_movimiento_caja('ingreso', 'venta_efectivo', $total_venta, $code, 'Venta en efectivo '.$code, 'Efectivo');
            } elseif (strcasecmp($metodo_venta, 'Tarjeta') === 0) {
                $this->registrar_movimiento_caja('info', 'venta_tarjeta', $total_venta, $code, 'Venta con tarjeta '.$code, 'Tarjeta');
            } elseif (strcasecmp($metodo_venta, 'Transferencia') === 0) {
                $this->registrar_movimiento_caja('info', 'venta_transferencia', $total_venta, $code, 'Venta por transferencia '.$code, 'Transferencia');
            }
        }
        
        if($this->input->post('credito') == 1)
        {
            $message = 'Ha creado una venta con código: '.$code.' a disposición de crédito';
            $this->insert_notification($message, base64_encode('admin/detalles_ventas/'.$code), 'creditos', 'Credito');
            return 1;
        }else {
            return 0;
        }
    }

    function create_sale_ajuste($code, $user_sale = '')
    {
        $name_res = trim((string)$this->input->post('responsable'));
        $responsable = $this->session->userdata('login_user_id');
        if ($name_res == '') $name_res = $this->getName('admin', $responsable);

        $data['responsable'] = $responsable;
        $data['name_res']    = $name_res;
        $data['branch_id']   = $this->session->userdata('branch_id');
        $data['code']        = $code;
        $data['sala']        = 0;
        $data['day']         = date('d');
        $data['week']        = date('W');
        $data['month']       = date('m');
        $data['year']        = date('Y');
        $fecha_post = $this->input->post('fecha');
        $data['date']        = $fecha_post ? date('Y-m-d', strtotime($fecha_post)) : date('Y-m-d');
        $data['time']        = date('H:i:s');

        if ($user_sale != '') {
            $data['user_sale'] = $user_sale;
        }

        $client_id = $this->input->post('client_id');
        $products  = $this->input->post('product');
        $amount    = $this->input->post('amount');
        $price     = $this->input->post('price');
        $discount  = $this->input->post('discount');
        $sub       = $this->input->post('sub');

        if (!is_array($products) || sizeof($products) == 0) {
            return false;
        }

        $cliente = null;
        $cliente_type = 2;
        if ($client_id > 0) {
            $cliente = $this->db->get_where('client', array('client_id' => $client_id))->row();
            if ($cliente) $cliente_type = $cliente->type;
        }
        $data['my'] = $cliente_type;

        $producto = array();
        $num_products = 0;

        // Precargar productos en una sola consulta
        $product_ids = array();
        foreach ($products as $pid) {
            if ($pid !== '' && $pid !== null) $product_ids[] = (int)$pid;
        }
        $products_map = array();
        if (!empty($product_ids)) {
            $this->db->where_in('products_id', array_unique($product_ids));
            foreach ($this->db->get('products')->result() as $prow) {
                $products_map[(int)$prow->products_id] = $prow;
            }
        }

        for ($i = 0; $i < sizeof($products); $i++) {
            $qty = isset($amount[$i]) ? floatval($amount[$i]) : 0;
            if ($qty <= 0 || $products[$i] == '') continue;

            $pid = (int)$products[$i];
            $producto_indi = isset($products_map[$pid]) ? $products_map[$pid] : null;
            if (!$producto_indi) continue;

            $iva = $producto_indi->iva ? 1 : 0;
            $price_i = isset($price[$i]) ? $price[$i] : 0;
            $discount_i = isset($discount[$i]) ? $discount[$i] : 0;
            $sub_i = isset($sub[$i]) ? $sub[$i] : ($qty * $price_i);

            $new_producto = array(
                'product' => $products[$i],
                'amount' => $qty,
                'price' => $price_i,
                'cost' => $producto_indi->cost,
                'price_my' => $producto_indi->precio_mayorista,
                'price_farma' => $producto_indi->farma,
                'price_ferretero' => isset($producto_indi->precio_ferretero) ? $producto_indi->precio_ferretero : 0,
                'discount' => $discount_i,
                'flete' => 0,
                'sub' => $sub_i,
                'sub_my' => $qty * $producto_indi->precio_mayorista,
                'sub_farma' => $qty * $producto_indi->farma,
                'sub_ferretero' => $qty * (isset($producto_indi->precio_ferretero) ? $producto_indi->precio_ferretero : 0),
                'iva' => $iva
            );
            array_push($producto, $new_producto);
            $num_products++;

            $products_id_2 = 0;
            $cost2 = $this->last_cost($products[$i], 0);
            if ($cost2 === null || $cost2 === '') $cost2 = $producto_indi->cost;

            if ($producto_indi->presentation == 'Caja') {
                $products_id_2 = $products[$i];
                $id_produ = $producto_indi->id_prod_matriz;
                $amount2 = $qty * $producto_indi->cnt_prod_matriz;
                if ($producto_indi->cnt_prod_matriz > 0) $cost2 = $cost2 / $producto_indi->cnt_prod_matriz;
            } else {
                $id_produ = $products[$i];
                $amount2 = $qty;
            }

            $lotes = $this->db->order_by('lote_id', 'ASC')->get_where('lotes', array('id_producto' => $id_produ, 'branch_id' => 0, 'existencia >' => 0))->result_array();
            $lote = !empty($lotes) ? $lotes[0] : array('code' => '');

            $dat2 = array();
            $dat2['price']         = $sub_i;
            $dat2['date']          = $data['date'];
            $dat2['code']          = isset($lote['code']) ? $lote['code'] : '';
            $dat2['products_id']   = $id_produ;
            $dat2['user_id']       = $responsable;
            $dat2['type']          = 0;
            $dat2['branch_id']     = 0;
            $dat2['amount']        = $amount2;
            $dat2['provider']      = $producto_indi->provider;
            $dat2['cost']          = $cost2;
            $dat2['description']   = 'Ajuste inventario';
            $dat2['activity_ref']  = $code;
            $dat2['products_id_2'] = $products_id_2;
            $dat2['iva']           = $iva;
            $dat2['status']        = 1;
            $this->db->insert('product_details', $dat2);

            $this->alerta_stock($id_produ);
            $message = 'Ajuste inventario '.$producto_indi->name.', ID: '.$products[$i].', Código: '.$code;
            $this->insert_binnacle($message);
        }

        if ($num_products == 0) {
            return false;
        }

        $data['num_products'] = $num_products;
        $data['products']     = json_encode($producto);

        $es_credito = ($this->input->post('credito') == 1);
        $metodo = $this->input->post('metodo');
        if ($metodo == '') $metodo = 'Efectivo';
        $total = floatval($this->input->post('ttl'));
        $data['total'] = $total;
        $data['metodo'] = $metodo;

        if ($es_credito) {
            $abono = floatval($this->input->post('pago'));
            if ($abono < 0) $abono = 0;
            if ($abono > $total) $abono = $total;
            $data['total_pagado'] = $abono;
            $data['cambio'] = 0;
            if ($metodo == 'Tarjeta') {
                $data['no_documento'] = $this->input->post('voucher');
            } elseif ($metodo == 'Transferencia') {
                $data['no_documento'] = $this->input->post('trans');
            } elseif ($metodo == 'Cheque') {
                $data['no_documento'] = $this->input->post('cheque');
            }
            $data['credito'] = 1;
            $data['estado']  = 1;
        } else {
            if ($metodo == 'Efectivo') {
                $pago = floatval($this->input->post('pago'));
                $change = floatval($this->input->post('change'));
                $data['total_pagado'] = $pago - $change;
                $data['cambio'] = $change;
            } elseif ($metodo == 'Tarjeta') {
                $data['total_pagado'] = $total;
                $data['no_documento'] = $this->input->post('voucher');
            } elseif ($metodo == 'Transferencia') {
                $data['total_pagado'] = $total;
                $data['no_documento'] = $this->input->post('trans');
            } elseif ($metodo == 'Cheque') {
                $data['total_pagado'] = $total;
                $data['no_documento'] = $this->input->post('cheque');
            }
            $data['credito'] = 0;
            $data['estado']  = 2;
        }

        $data['type']      = $cliente_type;
        $data['client_id'] = $client_id;
        $data['name']      = $cliente ? ($cliente->name.', '.$cliente->last_name) : 'Ajuste inventario';
        $data['nit']       = $cliente ? $cliente->nit : 'CF';
        $data['phone']     = $cliente ? $cliente->phone : '';
        $data['address']   = $cliente ? $cliente->address : '';
        $data['factura']   = 0;
        $data['details']   = 'Ajuste de inventario. '.trim((string)$this->input->post('nota'));

        $this->db->insert('sales', $data);

        if ($es_credito) {
            $abono = floatval($data['total_pagado']);
            if ($abono > 0) {
                $datain = array();
                $datain['date']        = $data['date'];
                $datain['week']        = date('W');
                $datain['month']       = date('m');
                $datain['year']        = date('Y');
                $datain['datetime']    = date('Y-m-d H:i');
                $datain['amount']      = $abono;
                $datain['responsable'] = $responsable;
                $datain['sale_ref']    = $code;
                $datain['origin']      = $metodo;
                $datain['details']     = $data['details'].' Abono inicial a crédito.';
                $datain['branch_id']   = $this->session->userdata('branch_id');
                $datain['status']      = 1;
                $this->db->insert('income', $datain);
            }
        } else {
            $datain = array();
            $datain['date']        = $data['date'];
            $datain['week']        = date('W');
            $datain['month']       = date('m');
            $datain['year']        = date('Y');
            $datain['datetime']    = date('Y-m-d H:i');
            $datain['amount']      = $total;
            $datain['responsable'] = $responsable;
            $datain['sale_ref']    = $code;
            $datain['origin']      = $metodo;
            $datain['details']     = $data['details'];
            $datain['branch_id']   = $this->session->userdata('branch_id');
            $datain['status']      = 1;
            $this->db->insert('income', $datain);
        }

        $message = 'Ha creado un ajuste de inventario con código: '.$code;
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/detalles_ventas/'.$code), 'ver_ventas', 'Ventas_update');

        if ($es_credito) {
            $abono = floatval($data['total_pagado']);
            if ($abono > 0 && strcasecmp($metodo, 'Efectivo') === 0) {
                $this->registrar_movimiento_caja('ingreso', 'abono_credito', $abono, $code, 'Abono inicial ajuste crédito '.$code, 'Efectivo');
            }
        } else {
            if (strcasecmp($metodo, 'Efectivo') === 0) {
                $this->registrar_movimiento_caja('ingreso', 'venta_efectivo', $total, $code, 'Ajuste inventario efectivo '.$code, 'Efectivo');
            } elseif (strcasecmp($metodo, 'Tarjeta') === 0) {
                $this->registrar_movimiento_caja('info', 'venta_tarjeta', $total, $code, 'Ajuste inventario tarjeta '.$code, 'Tarjeta');
            } elseif (strcasecmp($metodo, 'Transferencia') === 0) {
                $this->registrar_movimiento_caja('info', 'venta_transferencia', $total, $code, 'Ajuste inventario transferencia '.$code, 'Transferencia');
            }
        }

        if ($es_credito) {
            $message = 'Ha creado un ajuste de inventario con código: '.$code.' a disposición de crédito';
            $this->insert_notification($message, base64_encode('admin/detalles_ventas/'.$code), 'creditos', 'Credito');
            return 1;
        }

        return 0;
    }

    function apply_sale($code){
        $this->ensure_sales_credit_days_columns();
        $branch_id = $this->session->userdata('branch_id');
        if($this->input->post('ctz')==1){
            $dataCTZ['status'] = 0;
            $this->db->where('code', $code)->update('quotes',$dataCTZ);
        }
        
        if($this->input->post('factura')==1){
            $sala = 1;
        }else{$sala=0;}
         if($this->input->post('cui_v')==1) {
            $cui = 1;
        } else {
            $cui = 0;
        }
        
        $data['responsable'] = $this->session->userdata('login_user_id');
        $data['name_res']    = $this->getName('admin',$this->session->userdata('login_user_id'));
        $data['branch_id']   = $this->session->userdata('branch_id');
        $data['code']        = $code;
        $data['sala']        = $sala;
        $data['cui']        = $cui;
        $data['day']         = date('d');
        $data['week']        = date('W');
        $data['month']       = date('m');
        $data['year']        = date('Y');
        $data['date']        = date('Y-m-d');
        
        if(  $this->input->post('new_client') == '1' ) {
            
            $name  = $this->input->post('name');
            $nm = explode(',',$name);
            $datacl['name']      = $nm[0];
            $datacl['last_name'] = $nm[1];
            $datacl['nit']       = str_replace('-','', $this->input->post('nit'));
            $datacl['phone']     = $this->input->post('phone');
            $datacl['email']     = $this->input->post('email');
            $datacl['address']   = trim($this->input->post('address'));
            $datacl['type']      = $this->input->post('type');
            $datacl['branch_id'] = $this->session->userdata('branch_id');
            $datacl['status']    = 1;
            $datacl['responsable'] = $this->session->userdata('login_user_id');
            $datacl['date'] = date('Y-m-d H:i:s');
            $this->db->insert('client',$datacl);
            $client_id = $this->db->insert_id();

        }else {
            $client_id = $this->input->post('client_id');
        }
        
        $products    = $this->input->post('product');
        $amount      = $this->input->post('amount');
        $price       = $this->input->post('price');
        $cost        = $this->input->post('cost');
        $price_my    = $this->input->post('price_my');
        $price_farma = $this->input->post('price_farma');
        $price_ferretero = $this->input->post('price_ferretero');
        $discount    = $this->input->post('discount');
        $sub         = $this->input->post('sub');
        $sub_my      = $this->input->post('sub_my');
        $sub_farma   = $this->input->post('sub_farma');
        $sub_ferretero = $this->input->post('sub_ferretero');
        
        $num_products = sizeof($products);
        $cliente_type = 2;
        if ($client_id > 0) $cliente_type = $this->db->get_where('client',array('client_id'=>$client_id))->row()->type;
        $data['my']   = $cliente_type;
    
        $producto = array();
        
        for ($i=0; $i < $num_products ; $i++) {
            $producto_indi =  $this->db->get_where('products',array('products_id '=>$products[$i]))->row();
            $iva = 0;
            if (!$producto_indi->iva) $iva = 0;
            else $iva = 1;
            $new_producto = array('product'=>$products[$i], 'amount'=>$amount[$i], 'price'=>$price[$i], 'cost'=>$cost[$i], 'price_my'=>$price_my[$i], 'price_farma'=>$price_farma[$i], 'price_ferretero'=>(isset($price_ferretero[$i])?$price_ferretero[$i]:0), 'discount'=>$discount[$i], 'sub'=>$sub[$i], 'sub_my'=>$sub_my[$i], 'sub_farma'=>$sub_farma[$i], 'sub_ferretero'=>(isset($sub_ferretero[$i])?$sub_ferretero[$i]:0), 'iva'=>$iva);
            array_push($producto, $new_producto);
            
            $products_id_2 = 0; $cost2 = $cost[$i];
            if($producto_indi->presentation == 'Caja') {
                $products_id_2 = $products[$i];
                $id_produ      = $producto_indi->id_prod_matriz;
                $amount2       = $amount[$i]*$producto_indi->cnt_prod_matriz;
                if($producto_indi->cnt_prod_matriz > 0) $cost2 = $cost[$i] / $producto_indi->cnt_prod_matriz;
            } else {
                $id_produ = $products[$i];
                $amount2  = $amount[$i];
            }
            
            $lotes = $this->db->order_by('lote_id','ASC')->get_where('lotes',array('id_producto'=>$id_produ,'branch_id'=>$branch_id,'existencia >'=>0))->result_array();
            
            //foreach ($lotes as $lote) {
                # code...
              //  $stock = $lote['existencia'];
                
               if($producto_indi->presentation == 'Caja') {
                    
                      if($cliente_type==2) {
                        $dat2['price'] = $price[$i] / $producto_indi->cnt_prod_matriz;
                    }
                    if($cliente_type==1) {
                        $dat2['price'] = $price_my[$i] / $producto_indi->cnt_prod_matriz;
                    }
                    if($cliente_type==3) {
                        $dat2['price'] = $price_farma[$i] / $producto_indi->cnt_prod_matriz;
                    }elseif($cliente_type==4) {
                        $dat2['price'] = (isset($price_ferretero[$i]) ? $price_ferretero[$i] : 0) / $producto_indi->cnt_prod_matriz;
                    }else{
                        $dat2['price'] = $price[$i] / $producto_indi->cnt_prod_matriz;
                    }
                    
                }
                
                else{
                    
                    if($cliente_type==1) {
                        $dat2['price']       = $price[$i];
                    }
                    if($cliente_type==2) {
                        $dat2['price']       = $price_my[$i];
                    }
                    if($cliente_type==3) {
                        $dat2['price']       = $price_farma[$i];
                    }
                    elseif($cliente_type==4) {
                        $dat2['price']       = isset($price_ferretero[$i]) ? $price_ferretero[$i] : 0;
                    }
                    else
                    {
                        $dat2['price']       = $price[$i];
                    }
                }
              /*  if($amount2 > 0) {
                    if($lote['existencia'] > $amount2) {*/
                        
                        $dat2['date']          = date('Y-m-d');
                        $dat2['code']          = $lote['code'];
                        $dat2['products_id']   = $id_produ;
                        $dat2['user_id']       = $this->session->userdata('login_user_id');
                        $dat2['type']          = 0;
                        $dat2['branch_id']     = $this->session->userdata('branch_id');
                        $dat2['amount']        = $amount2;
                        $dat2['provider']      = $producto_indi->provider; 
                        $dat2['cost']          = $cost2;
                        $dat2['description']   = "Venta";
                        $dat2['activity_ref']  = $code;
                        $dat2['status']           = 1;
                        $dat2['products_id_2'] = $products_id_2;
                        $dat2['iva']           = $iva;
                    
                        $this->db->insert('product_details', $dat2);
                        
                    /*  $new_existencia = $lote['existencia'] - $amount2;
                        $this->db->where('lote_id', $lote['lote_id']);
                        $this->db->update('lotes',array('existencia'=>$new_existencia));
                        break;
                    } else {
                        $dat2['date']          = date('Y-m-d');
                        $dat2['code']          = $lote['code'];
                        $dat2['products_id']   = $id_produ;
                        $dat2['user_id']       = $this->session->userdata('login_user_id');
                        $dat2['type']          = 0;
                        $dat2['branch_id']     = $this->session->userdata('branch_id');
                        $dat2['amount']        = $lote['existencia'];
                        $dat2['provider']      = $producto_indi->provider;
                        $dat2['cost']          = $cost2;
                        $dat2['description']   = "Venta";
                        $dat2['activity_ref']  = $code;
                        $dat2['status']           = 1;
                        $dat2['products_id_2'] = $products_id_2;
                        $dat2['iva']           = $iva;
                        
                        $this->db->insert('product_details', $dat2);  
                        
                        $amount2 = $amount2 - $lote['existencia'];
                        
                        $new_existencia = 0;
                        $this->db->where('lote_id', $lote['lote_id']);
                        $this->db->update('lotes',array('existencia'=>$new_existencia));
                    }
                }
            }*/
            
            $name = $producto_indi->name;
            $message = 'Aplicó '.$name.', ID: '.$products[$i].', Venta: '.$code;
            $this->insert_binnacle($message);
        }
        
        $data['num_products'] = $num_products;
        $data['products']     = json_encode($producto);

        $metodo = $this->input->post('metodo');
        $total = $this->input->post('ttl');
        $data['total'] = $total;

        if($metodo == 'Efectivo'){
            $total_pago = $this->input->post('pago') - $this->input->post('change');
            $data['total_pagado'] = $total_pago + $this->db->get_where('sales', array('code'=>$code))->row()->total_pagado;
            $data['cambio'] = $this->input->post('change');
        }elseif($metodo == 'Tarjeta'){
            $data['total_pagado'] =  $total;
            $data['no_documento'] = $this->input->post('voucher');
        }elseif($metodo == 'Transferencia'){
            $data['total_pagado'] =  $total;
            $data['no_documento'] = $this->input->post('trans');
        }elseif($metodo == 'Cheque'){
            $data['total_pagado'] =  $total;
            $data['no_documento'] = $this->input->post('cheque');
        }

        $data['metodo'] = $this->input->post('metodo');
        
        if($this->input->post('credito') !='')
            $crd = $this->input->post('credito');
        else
            $crd = 0;
            
        $data['credito']       = $crd;
        $credit_terms = $this->build_sale_credit_terms(((int)$crd === 1), isset($data['date']) ? $data['date'] : date('Y-m-d'));
        $data['dias_credito']  = $credit_terms['dias_credito'];
        $data['date_due']      = $credit_terms['date_due'];
        $data['type']          = $this->input->post('type');
        $data['shipping']      = $this->input->post('shipping');
        $data['shipping_cost'] = $this->input->post('shipping_cost');
        $data['client_id']     = $client_id;
        
        if($this->input->post('name') !=''){
            $data['name']  = $this->input->post('name').$this->input->post('last_name');
        }else{
            $data['name']  = 'Consumidor Final';
        }
        if($this->input->post('nit') != ''){
            $data['nit'] = str_replace('-','', $this->input->post('nit'));
        }else{
            $data['nit'] = 'CF';
        }
        
        $data['phone']         = $this->input->post('phone');
        $data['address']       = trim($this->input->post('address'));
        $data['factura']       = 1;
        $data['delivery']      = trim($this->input->post('delivery'));
        $data['details']       = trim($this->input->post('details'));
        $data['FEL']           = $this->input->post('FEL');
        $data['xml_fel']       = $this->input->post('xml_fel');
        $data['code_fel']      = $this->input->post('code_fel');
        $data['date_fel']      = $this->input->post('date_fel');
        $data['serie_fel']     = $this->input->post('serie_fel');
        $data['numero_fel']    = $this->input->post('numero_fel');
        // Crédito debe quedar en estado 1 (activo). 5 = aplicado/guardado solo para no crédito.
        $data['estado']        = ((int)$crd === 1) ? 1 : 5;

        $this->db->insert('sales', $data);
        $sales_id = $this->db->insert_id();
        
        $message = 'Ha creado una venta con código: '.$code;
        $this->insert_binnacle($message);
        
        if($this->input->post('credito') == 1)
        {
            $message = 'Ha creado una venta con código: '.$code.' a disposición de crédito';
            $this->insert_notification($message, base64_encode('admin/detalles_ventas/'.$code), 'creditos', 'Credito');
            return 1;
        }else {
            return 0;
        }
    }
    
    function eliminarPAplicado($id, $code)
    {
        $product_id = $id; $restar = 0; $total = 0;
        $prod = $this->db->get_where('products', array('products_id'=>$id))->row_array();
        if ($prod['presentation'] == "Caja") $product_id = $prod['id_prod_matriz'];
        //$to = $this->db->get_where('sales', array('code' => $code))->row()->total;
        $info = $this->db->get_where('product_details', array('products_id' => $product_id, 'activity_ref'=>$code, 'estado'=>1))->result_array();
        foreach ($info as $if) {
            //$lote = $this->db->get_where('lotes', array('code'=>$if['code'], 'id_producto'=>$product_id))->row_array();
            //$new_existencia = $lote['existencia'] + $if['amount'];
            //$this->db->where('lote_id', $lote['lote_id']);
            //$this->db->update('lotes',array('existencia'=>$new_existencia));
            
            $data1['estado'] = 0;
            $data1['status'] = 0;
            $this->db->where('product_details_id',$if['product_details_id']);
            $this->db->update('product_details', $data1);
        }
        /*
        $info = $this->db->query("SELECT * FROM product_details WHERE estado = 1 AND activity_ref = '$code' GROUP BY products_id")->result_array();
        foreach ($info as $if) {
            $prd = $if['price'];  
            $total += $prd;
        }
        $data['total'] = $total;
        $this->db->where('code',$code);
        $this->db->update('sales', $data);*/
        //log_message('error','total'.$total);
    }
    
    function apply_to_sale($code) {
        $this->ensure_sales_credit_days_columns();
        $branch_id = $this->session->userdata('branch_id');
        $total = 0; $subtotal = 0;
        
        $client_id            = $this->db->get_where('sales',array('code'=>$code))->row()->client_id;
        $cliente_type         = $this->db->get_where('client',array('client_id'=>$client_id))->row()->type;
        
        
        
        // $data['responsable'] = $this->session->userdata('login_user_id');
        $data['name_res']    = $this->getName('admin',$this->session->userdata('login_user_id'));
        $data['code']        = $code;
        $data['day']         = date('d');
        $data['week']        = date('W');
        $data['month']       = date('m');
        $data['year']        = date('Y');
        $data['date']        = date('Y-m-d');
        $data['time']        = date('H:i:s');
        $data['user_sale']   = $this->session->userdata('login_user_id');
        $data['cui']         = $this->input->post('cui');
        
        $metodo = $this->input->post('metodo');
        $total = $this->input->post('ttl');
        $data['total'] = $total;

        if($metodo == 'Efectivo'){
            $total_pago = $this->input->post('pago') - $this->input->post('change');
            $data['total_pagado'] = $total_pago + $this->db->get_where('sales', array('code'=>$code))->row()->total_pagado;
            $data['cambio'] = $this->input->post('change');
        }elseif($metodo == 'Tarjeta'){
            $data['total_pagado'] =  $total;
            $data['no_documento'] = $this->input->post('voucher');
        }elseif($metodo == 'Transferencia'){
            $data['total_pagado'] =  $total;
            $data['no_documento'] = $this->input->post('trans');
        }elseif($metodo == 'Cheque'){
            $data['total_pagado'] =  $total;
            $data['no_documento'] = $this->input->post('cheque');
        }

        $data['metodo'] = $this->input->post('metodo');
        
        $producto = array();
        
        $products    = $this->input->post('product_id');
        $amount      = $this->input->post('amountx');
        $cost        = $this->input->post('costx');
        $price       = $this->input->post('pricex');
        $price_my    = $this->input->post('pricex_my');
        $price_farma = $this->input->post('pricex_farma');
        $price_ferretero = $this->input->post('pricex_ferretero');
        $discount    = $this->input->post('discountx');
        $sub         = $this->input->post('subx');
        $sub_my      = $this->input->post('subx_my');
        $sub_farma   = $this->input->post('subx_farma');
        $sub_ferretero = $this->input->post('subx_ferretero');
        $num_productsx = sizeof($products);
        
/*      $detalle_venta = $this->db->get_where('product_details',array('activity_ref'=>$code))->result_array();
        foreach($detalle_venta as $row){
        $lote = $this->db->get_where('lotes',array('code'=>$row['code'],'id_producto'=>$row['products_id']))->row_array();
        $data_lote['existencia'] = $lote['existencia']-$row['amount'];
        $this->db->where('lote_id', $lote['lote_id']);
        $this->db->update('lotes', $data_lote);    
        }*/
        
        $data3['status'] = 1;
        $this->db->where('estado', 1);
        $this->db->where('activity_ref', $code);
        $this->db->update('product_details', $data3);
            
        for ($i=0; $i < $num_productsx ; $i++) {
            $producto_indi =  $this->db->get_where('products',array('products_id '=>$products[$i]))->row();
            $iva = 0;
            if (!$producto_indi->iva) $iva = 0;
            else $iva = 1;
            $new_producto = array('product'=>$products[$i], 'amount'=>$amount[$i], 'price'=>$price[$i], 'cost'=>$cost[$i], 'price_my'=>$price_my[$i], 'price_farma'=>$price_farma[$i], 'price_ferretero'=>(isset($price_ferretero[$i])?$price_ferretero[$i]:0), 'discount'=>$discount[$i], 'sub'=>$sub[$i], 'sub_my'=>$sub_my[$i], 'sub_farma'=>$sub_farma[$i], 'sub_ferretero'=>(isset($sub_ferretero[$i])?$sub_ferretero[$i]:0), 'iva'=>$iva);
            array_push($producto, $new_producto);
        }
        
        $products    = $this->input->post('product');
        $amount      = $this->input->post('amount');
        $cost        = $this->input->post('cost');
        $price       = $this->input->post('price');
        $price_my    = $this->input->post('price_my');
        $price_farma = $this->input->post('price_farma');
        $price_ferretero = $this->input->post('price_ferretero');
        $discount    = $this->input->post('discount');
        $sub         = $this->input->post('sub');
        $sub_my      = $this->input->post('sub_my');
        $sub_farma   = $this->input->post('sub_farma');
        $sub_ferretero = $this->input->post('sub_ferretero');
        
        $num_products = sizeof($products);
        for ($i=0; $i < $num_products ; $i++) { 
            $subtotal = 0;
            $producto_indi =  $this->db->get_where('products',array('products_id '=>$products[$i]))->row();
            $iva = 0;
            if (!$producto_indi->iva) $iva = 0;
            else $iva = 1;
            $new_producto = array('product'=>$products[$i], 'amount'=>$amount[$i], 'price'=>$price[$i], 'cost'=>$cost[$i], 'price_my'=>$price_my[$i], 'price_farma'=>$price_farma[$i], 'price_ferretero'=>(isset($price_ferretero[$i])?$price_ferretero[$i]:0), 'discount'=>$discount[$i], 'sub'=>$sub[$i], 'sub_my'=>$sub_my[$i], 'sub_farma'=>$sub_farma[$i], 'sub_ferretero'=>(isset($sub_ferretero[$i])?$sub_ferretero[$i]:0), 'iva'=>$iva);
            array_push($producto, $new_producto);
            
            $subtotal = ($amount[$i] * $price[$i]);
            $total += $subtotal;
            
            $products_id_2 = 0; $cost2 = $cost[$i];
            if($producto_indi->presentation == 'Caja') {
                $products_id_2 = $products[$i];
                $id_produ = $producto_indi->id_prod_matriz;
                $amount2  = $amount[$i]*$producto_indi->cnt_prod_matriz;
                if($producto_indi->cnt_prod_matriz > 0) 
                $cost2 = $cost[$i] / $producto_indi->cnt_prod_matriz;
            } else {
                $id_produ = $products[$i];
                $amount2  = $amount[$i];
            }
            
            $lotes = $this->db->order_by('lote_id','ASC')->get_where('lotes',array('id_producto'=>$id_produ,'branch_id'=>$branch_id,'existencia >'=>0))->result_array();
            
           // foreach ($lotes as $lote) {
                # code...
             //   $stock = $lote['existencia'];
                
                if($producto_indi->presentation == 'Caja') {
                    
                      if($cliente_type==2) {
                        $dat2['price'] = $price[$i] / $producto_indi->cnt_prod_matriz;
                    }
                    if($cliente_type==1) {
                        $dat2['price'] = $price_my[$i] / $producto_indi->cnt_prod_matriz;
                    }
                    if($cliente_type==3) {
                        $dat2['price'] = $price_farma[$i] / $producto_indi->cnt_prod_matriz;
                    }elseif($cliente_type==4) {
                        $dat2['price'] = (isset($price_ferretero[$i]) ? $price_ferretero[$i] : 0) / $producto_indi->cnt_prod_matriz;
                    }else{
                        $dat2['price'] = $price[$i] / $producto_indi->cnt_prod_matriz;
                    }
                    
                }
                
                else{
                    
                    if($cliente_type==2) {
                        $dat2['price']       = $price[$i];
                    }
                    if($cliente_type==1) {
                        $dat2['price']       = $price_my[$i];
                    }
                    if($cliente_type==3) {
                        $dat2['price']       = $price_farma[$i];
                    }elseif($cliente_type==4) {
                        $dat2['price']       = isset($price_ferretero[$i]) ? $price_ferretero[$i] : 0;
                    }else{
                        $dat2['price']       = $price[$i];
                    }
                    
                }
                

            //    if ($amount2 > 0) {
                //    if($lote['existencia'] > $amount2) {
                        
                        $dat2['date']          = date('Y-m-d');
                        $dat2['code']          = $lote['code'];
                        $dat2['products_id']   = $id_produ;
                        $dat2['user_id']       = $this->session->userdata('login_user_id');
                        $dat2['type']          = 0;
                        $dat2['branch_id']     = $this->session->userdata('branch_id');
                        $dat2['amount']        = $amount2;
                        $dat2['provider']      = $producto_indi->provider; 
                        $dat2['cost']          = $cost2;
                        $dat2['description']   = "Venta";
                        $dat2['activity_ref']  = $code;
                        $dat2['products_id_2'] = $products_id_2;
                        $dat2['iva']           = $iva;
                    
                        $this->db->insert('product_details', $dat2);  
                 /*       
                        $new_existencia = $lote['existencia'] - $amount2;
                        $this->db->where('lote_id', $lote['lote_id']);
                        $this->db->update('lotes',array('existencia'=>$new_existencia));
                        break;
                    } else {
                        $dat2['date']          = date('Y-m-d');
                        $dat2['code']          = $lote['code'];
                        $dat2['products_id']   = $id_produ;
                        $dat2['user_id']       = $this->session->userdata('login_user_id');
                        $dat2['type']          = 0;
                        $dat2['branch_id']     = $this->session->userdata('branch_id');
                        $dat2['amount']        = $lote['existencia'];
                        $dat2['provider']      = $producto_indi->provider;
                        $dat2['cost']          = $cost2;
                        $dat2['description']   = "Venta";
                        $dat2['activity_ref']  = $code;
                        $dat2['products_id_2'] = $products_id_2;
                        $dat2['iva']           = $iva;
                        
                        $this->db->insert('product_details', $dat2);  
                        
                        $amount2 = $amount2 - $lote['existencia'];
                        
                        $new_existencia = 0;
                        $this->db->where('lote_id', $lote['lote_id']);
                        $this->db->update('lotes',array('existencia'=>$new_existencia));
                    }
                }
            }*/
            
            $this->alerta_stock($id_produ);

            $name = $producto_indi->name;
            $message = 'Vendió '.$name.', ID: '.$products[$i].', Venta: '.$code;
            $this->insert_binnacle($message);
        }
        $total = $this->input->post('ttl');
        $total_pagado = $this->input->post('total_pagado');
        $data['estado'] = 2;
         if ($this->input->post('credito')!=1) {
            $data['estado'] = 2;
            $data['credito'] = 0;
            $credit_terms = $this->build_sale_credit_terms(false);
            $data['dias_credito'] = $credit_terms['dias_credito'];
            $data['date_due'] = $credit_terms['date_due'];
        } else {
            $data['estado'] = 1;
            $data['credito'] = 1;
            $sale_date = !empty($data['date']) ? $data['date'] : date('Y-m-d');
            $credit_terms = $this->build_sale_credit_terms(true, $sale_date);
            $data['dias_credito'] = $credit_terms['dias_credito'];
            $data['date_due'] = $credit_terms['date_due'];
        }
        
        $data['num_products'] = $num_products + $num_productsx;
        $data['products']     = json_encode($producto);

        $data['total'] = $this->input->post('ttl');

        $this->db->where('code', $code);
        $query = $this->db->update('sales', $data);
        
        $message = 'Ha creado una venta con código: '.$code;
        $this->insert_binnacle($message);
        
        return $query;
    }
    
    function edit_sale($code) 
    {
        log_message('error','aca entro');
        $this->ensure_sales_credit_days_columns();
        $branch_id            = $this->session->userdata('branch_id');
        
        $client_id            = $this->db->get_where('sales',array('code'=>$code))->row()->client_id;
        $cliente_type         = $this->db->get_where('client',array('client_id'=>$client_id))->row()->type;
        
        $total = 0; $subtotal = 0;
        $data['responsable'] = $this->session->userdata('login_user_id');
        $data['name_res']    = $this->getName('admin',$this->session->userdata('login_user_id'));
        $data['code']        = $code;
        $data['day']         = date('d');
        $data['week']        = date('W');
        $data['month']       = date('m');
        $data['year']        = date('Y');
        $data['date']        = date('Y-m-d');
        
        
        
        $products    = $this->input->post('product_id');
        $amount      = $this->input->post('amountx');
        $cost        = $this->input->post('costx');
        $price       = $this->input->post('pricex');
        $price_my    = $this->input->post('pricex_my');
        $price_farma = $this->input->post('pricex_farma');
        $price_ferretero = $this->input->post('pricex_ferretero');
        $discount    = $this->input->post('discountx');
        $sub         = $this->input->post('subx');
        $sub_my      = $this->input->post('subx_my');
        $sub_farma   = $this->input->post('subx_farma');
        $sub_ferretero = $this->input->post('subx_ferretero');
        $num_productsx = sizeof($products);
        
        
        
        $producto = array();
        
        for ($i=0; $i < $num_productsx ; $i++) {
            $producto_indi =  $this->db->get_where('products',array('products_id '=>$products[$i]))->row();
            $iva = 0;
            if (!$producto_indi->iva) $iva = 0;
            else $iva = 1;
            $new_producto = array('product'=>$products[$i], 'amount'=>$amount[$i], 'price'=>$price[$i], 'cost'=>$cost[$i], 'price_my'=>$price_my[$i], 'price_farma'=>$price_farma[$i], 'price_ferretero'=>(isset($price_ferretero[$i])?$price_ferretero[$i]:0), 'discount'=>$discount[$i], 'sub'=>$sub[$i], 'sub_my'=>$sub_my[$i], 'sub_farma'=>$sub_farma[$i], 'sub_ferretero'=>(isset($sub_ferretero[$i])?$sub_ferretero[$i]:0), 'iva'=>$iva);
            array_push($producto, $new_producto);
        }
        
        $products    = $this->input->post('product');
        $amount      = $this->input->post('amount');
        $cost        = $this->input->post('cost');
        $price       = $this->input->post('price');
        $price_my    = $this->input->post('price_my');
        $price_farma = $this->input->post('price_farma');
        $price_ferretero = $this->input->post('price_ferretero');
        $discount    = $this->input->post('discount');
        $sub         = $this->input->post('sub');
        $sub_my      = $this->input->post('sub_my');
        $sub_farma   = $this->input->post('sub_farma');
        $sub_ferretero = $this->input->post('sub_ferretero');
        
        $num_products = sizeof($products);
        for ($i=0; $i < $num_products ; $i++) 
        { 
            $subtotal = 0;
            $producto_indi = $this->db->get_where('products',array('products_id '=>$products[$i]))->row();
            $iva = 0;
            if (!$producto_indi->iva) $iva = 0;
            else $iva = 1;
            $new_producto = array('product'=>$products[$i], 'amount'=>$amount[$i], 'price'=>$price[$i], 'cost'=>$cost[$i], 'price_my'=>$price_my[$i], 'price_farma'=>$price_farma[$i], 'price_ferretero'=>(isset($price_ferretero[$i])?$price_ferretero[$i]:0), 'discount'=>$discount[$i], 'sub'=>$sub[$i], 'sub_my'=>$sub_my[$i], 'sub_farma'=>$sub_farma[$i], 'sub_ferretero'=>(isset($sub_ferretero[$i])?$sub_ferretero[$i]:0), 'iva'=>$iva);
            array_push($producto, $new_producto);
            
            $subtotal = ($amount[$i] * $price[$i]);
            $total += $subtotal;
            
            $products_id_2 = 0; $cost2 = $cost[$i];
            if($producto_indi->presentation == 'Caja') {
                $products_id_2 = $products[$i];
                $id_produ = $producto_indi->id_prod_matriz;
                $amount2  = $amount[$i]*$producto_indi->cnt_prod_matriz;
                if($producto_indi->cnt_prod_matriz > 0){
                    $cost2 = $cost[$i] / $producto_indi->cnt_prod_matriz;
                }
            }
            
            
            else {
                $id_produ = $products[$i];
                $amount2  = $amount[$i];
            }
            
            $lotes = $this->db->order_by('lote_id','ASC')->get_where('lotes',array('id_producto'=>$id_produ,'branch_id'=>$branch_id,'existencia >'=>0))->result_array();
            
           // foreach ($lotes as $lote) {
                # code...
                //$stock = $lote['existencia'];
                
                 if($producto_indi->presentation == 'Caja') {
                    
                     if($cliente_type==1) {
                        $dat2['price'] = $price_my[$i] / $producto_indi->cnt_prod_matriz;
                    }
                    elseif($cliente_type==2) {
                        $dat2['price'] = $price[$i] / $producto_indi->cnt_prod_matriz;
                    }
                    elseif($cliente_type==3) {
                        $dat2['price'] = $price_farma[$i] / $producto_indi->cnt_prod_matriz;
                    }
                    elseif($cliente_type==4) {
                        $dat2['price'] = (isset($price_ferretero[$i]) ? $price_ferretero[$i] : 0) / $producto_indi->cnt_prod_matriz;
                    }
                    else{
                        $dat2['price'] = $price[$i] / $producto_indi->cnt_prod_matriz;
                    }
                    
                }
                
                else{
                    
                    if($cliente_type==1) {
                        $dat2['price']       = $price_my[$i];
                    }
                    elseif($cliente_type==2) {
                        $dat2['price']       = $price[$i];
                    }
                    elseif($cliente_type==3) {
                        $dat2['price']       = $price_farma[$i];
                    }
                    elseif($cliente_type==4) {
                        $dat2['price']       = isset($price_ferretero[$i]) ? $price_ferretero[$i] : 0;
                    }
                    else {
                        $dat2['price']       = $price[$i];
                    }
                }
                
                
              //  if ($amount2 > 0) {
               //     if($lote['existencia'] > $amount2) {
                        
                        $dat2['date']          = date('Y-m-d');
                        $dat2['code']          = $lote['code'];
                        $dat2['products_id']   = $id_produ;
                        $dat2['user_id']       = $this->session->userdata('login_user_id');
                        $dat2['type']          = 0;
                        $dat2['branch_id']     = $this->session->userdata('branch_id');
                        $dat2['amount']        = $amount2;
                        $dat2['provider']      = $producto_indi->provider; 
                        $dat2['provider']      = $producto_indi->provider; 
                        $dat2['cost']          = $cost2;
                        $dat2['description']   = "Venta";
                        $dat2['activity_ref']  = $code;
                        $dat2['products_id_2'] = $products_id_2;
                        $dat2['iva']           = $iva;
                        $dat2['status']        = 1;
                    
                        $this->db->insert('product_details', $dat2);  
                        
                 /*       $new_existencia = $lote['existencia'] - $amount2;
                        $this->db->where('lote_id', $lote['lote_id']);
                        $this->db->update('lotes',array('existencia'=>$new_existencia));
                        break;
                    } else {
                        $dat2['date']          = date('Y-m-d');
                        $dat2['code']          = $lote['code'];
                        $dat2['products_id']   = $id_produ;
                        $dat2['user_id']       = $this->session->userdata('login_user_id');
                        $dat2['type']          = 0;
                        $dat2['branch_id']     = $this->session->userdata('branch_id');
                        $dat2['amount']        = $lote['existencia'];
                        $dat2['provider']      = $producto_indi->provider;
                        $dat2['cost']          = $cost2;
                        $dat2['description']   = "Venta";
                        $dat2['activity_ref']  = $code;
                        $dat2['products_id_2'] = $products_id_2;
                        $dat2['iva']           = $iva;
                        $dat2['status']        = 1;
                        
                        $this->db->insert('product_details', $dat2);  
                        
                        $amount2 = $amount2 - $lote['existencia'];
                        
                        $new_existencia = 0;
                        $this->db->where('lote_id', $lote['lote_id']);
                        $this->db->update('lotes',array('existencia'=>$new_existencia));
                    }
                }
            }*/
            
            $this->alerta_stock($id_produ);

            $name = $producto_indi->name;
            $message = 'Aplicó '.$name.', ID: '.$products[$i].', Venta: '.$code;
            $this->insert_binnacle($message);
        }
        $total = $this->input->post('total');
        
        $data['num_products'] = $num_products + $num_productsx;
        $data['products']     = json_encode($producto);

        $data['total'] = $this->input->post('ttl');

        // Guardar crédito + plazo (1-30/31-60/61-90/91+)
        if ($this->input->post('credito') != 1) {
            $data['credito'] = 0;
            $credit_terms = $this->build_sale_credit_terms(false);
            $data['dias_credito'] = $credit_terms['dias_credito'];
            $data['date_due'] = $credit_terms['date_due'];
        } else {
            $data['credito'] = 1;
            $data['estado'] = 1;
            $sale_date = !empty($data['date']) ? $data['date'] : date('Y-m-d');
            $credit_terms = $this->build_sale_credit_terms(true, $sale_date);
            $data['dias_credito'] = $credit_terms['dias_credito'];
            $data['date_due'] = $credit_terms['date_due'];
        }

        $this->db->where('code', $code);
        $query = $this->db->update('sales', $data);
        
        $message = 'Ha editado una venta con código: '.$code;
        $this->insert_binnacle($message);
        
        return $query;
    }
    
    function generar_venta($code) {
        $total = 0;
        $sale = $this->db->get_where('sales', array('code'=>$code))->row_array();
        $prods = json_decode($sale['products']);
        $data['estado'] = 1;
        $data['date']   = date("Y-m-d");
        
        $data_det['status'] = 1;
        $this->db->where('description', 'Venta');
        $this->db->where('activity_ref', $code);
        $this->db->update('product_details', $data_det);
        
        for ($i=0; $i < count($prods); $i++) {
            $pd_id = $prods[$i]->product;
            $producto_indi =  $this->db->get_where('products',array('products_id '=>$pd_id))->row();
            if ($producto_indi->presentacion != 'Caja') {
                $lote_id=0;
                //echo 'producto: '.$pd_id.'- lote'.$lote_id;
                $lote = $this->db->get_where('lotes', array('status' => 1,'id_producto'=> $pd_id,'branch_id'=>$this->session->userdata('branch_id')))->result_array();
                //echo 'lotes'.print_r($lote);
                $bool=1;
                $existencia=0;
                $hoy = date('Y-m-d');
                /*foreach($lote as $row)
                {
                    //echo 'id_lote:  '.$row['lote_id'];
                    if(($row['existencia']>0) && ($row['fecha_vencimiento'] > $hoy)&&($bool=1)){
                     $lote_id= $row['lote_id'];
                     $existencia = $row['existencia'];
                     $bool = 0;
                    }
                }  
                //echo 'lote: '.$lote_id.'- existe'.$existencia;
                if($bool==0){
                    $dat_lote_detail['lote_id'] = $lote_id;
                    $dat_lote_detail['code']    = $code;
                    $dat_lote_detail['cantidad']= $prods[$i]->amount;
                    $this->db->insert('lote_detail', $dat_lote_detail);
                    
                    $datalot['existencia']       = $existencia-$prods[$i]->amount;
                    $this->db->where('lote_id', $lote_id);
                    $this->db->update('lotes', $datalot);
                }*/
            }
            $this->alerta_stock($pd_id);

            $name = $this->db->get_where('products',array('products_id'=>$pd_id))->row()->name;
            $message = 'Vendió '.$name.', ID: '.$pd_id.', Venta: '.$code;
            $this->insert_binnacle($message);
            
            $total += $prods[$i]->sub;
        }
        
        if(($sale['credito'] == 1 && $sale['total_pagado'] > 0)|| $this->input->post('credito') == 1)
        {
            /*$data_ct['date']      = date('d/m/Y');
            $data_ct['sales_id']  = $sale['sales_id'];
            $data_ct['method']    = $sale['metodo'];
            $data_ct['amount']    = $sale['total_pagado'];
            $data_ct['status']    = 1;

            $this->db->insert('credit_details', $data_ct);
            
            $datain['date']         = date('Y-m-d');
            $datain['week']         = date('W');
            $datain['month']        = date('m');
            $datain['year']         = date('Y');
            $datain['datetime']     = date('Y-m-d H:i');
            $datain['amount']       = $sale['total_pagado'];
            $datain['responsable']  = $sale['responsable'];
            $datain['sale_ref']     = $code;
            $datain['origin']       = $sale['metodo'];
            $datain['details']      = trim($sale['details']);
            $datain['branch_id']    = $this->session->userdata('branch_id');
            $datain['status']       = 1;
            $this->db->insert('income', $datain);*/
        }

        if(!$sale['credito'])
        {
            $datain['date']         = date('Y-m-d');
            $datain['week']         = date('W');
            $datain['month']        = date('m');
            $datain['year']         = date('Y');
            $datain['datetime']     = date('Y-m-d H:i');
            $datain['amount']       = $sale['total'];
            $datain['responsable']  = $sale['responsable'];
            $datain['sale_ref']     = $code;
            $datain['origin']       = $sale['metodo'];
            $datain['details']      = trim($sale['details']);
            $datain['branch_id']    = $this->session->userdata('branch_id');
            $datain['status']       = 1;
            $this->db->insert('income', $datain);
        }
        log_message('error','credito'.$this->input->post('credito'));
        if($this->input->post('credito') != 1){
            $data['estado'] = 2;
            $data['total_pagado']= 0;
            $data['credito'] = 0;
            $data['dias_credito'] = 0;
            $data['date_due'] = null;
        }else{
            $data['estado'] = 1;
            $data['credito'] = 1;
            $sale_date = !empty($data['date']) ? $data['date'] : (isset($sale['date']) ? $sale['date'] : date('Y-m-d'));
            $credit_terms = $this->build_sale_credit_terms(true, $sale_date);
            $data['dias_credito'] = $credit_terms['dias_credito'];
            $data['date_due'] = $credit_terms['date_due'];
        }
        $this->db->where('code', $code);
        $this->db->update('sales', $data);
        
        if($sale['credito'] == 1) {
            $message = 'Ha creado una venta con código: '.$code.' a disposición de crédito';
            $this->insert_notification($message, base64_encode('admin/detalles_ventas/'.$code), 'creditos', 'Credito');
            return 1;
        } else {
            return 0;
        }
    }
    
    function alerta_stock($product_id='')
    {
        $name = $this->db->get_where('products',array('products_id'=>$product_id))->row()->name;
        $alert = $this->db->get_where('products',array('products_id'=>$product_id))->row()->alert;
        $stock_bodega = $this->get_stock($product_id, 0);

        if ($stock_bodega <= $alert && $stock_bodega > 0) {
            $message = 'Vendió el producto: '.$name.', y cambio a estado de Alerta en bodega';
            $this->insert_notification($message, base64_encode('admin/producto_detalle/'.$product_id), 'alertas_productos', 'Alerta');
        }
    }

    function send_email_sale($client_id, $code)
    {
        $destino = $this->db->get_where('client',array('client_id'=>$client_id))->row()->email;
        if($this->db->get_where('settings', array('type'=>'noti_email'))->row()->description == 1 && $destino!=''){

            $msg = 'Nuevo mensaje recibido a tráves del sitio web, los datos son los siguientes: <br><br>';
            $msg .= '<b>Ingresa al siguiente link:</b><a href="'.base_url().'admin/export_pdf/ventaFEL/'.$code.'"> Factura </a><br>';

            require("class.phpmailer.php");
            $emails = $destino;
            $mail = new PHPMailer(); 
            $mail->CharSet = 'UTF-8';
            $mail->IsHTML(true);
            $mail->IsMail();
            $mail->addReplyTo($destino);
            $mail->Subject = 'datos de la venta';
            $mail->SetFrom('no-reply@msbox.gt', 'Datos de la venta');
            $mail->AddAddress($emails);
            $data = array(
                'email_msg' => $msg,
                'asuntico' => 'Datos de la venta'
            );
            $mail->Body = $this->load->view('backend/mails/notify.php',$data,TRUE);
            if(!$mail->Send()) {
                echo "Mailer Error: " . $mail->ErrorInfo;
            }

        } 
        
        $phone = $this->db->get_where('client',array('client_id'=>$client_id))->row()->phone;
        if($this->db->get_where('settings', array('type'=>'whatsapp'))->row()->description == 1 && $this->db->get_where('settings', array('type'=>'code'))->row()->description != '' &&  $phone !='' ){
        $code = $this->db->get_where('settings', array('type'=>'code'))->row()->description ;
        $token  = $code;
        $telefono = '502'.$phone;
        $mensaje = 'Ingresa al siguiente link:'.base_url().'admin/export_pdf/ventaFEL/'.$code;
        
        $curl = curl_init();
        curl_setopt_array($curl, array(
            CURLOPT_URL => 'https://msalerts.com/api/sendMessage',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => '',
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => '5L',
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_CUSTOMREQUEST => 'POST',
            CURLOPT_POSTFIELDS => 'token='.$token.'&phone='.$telefono.'&message='.urlencode($mensaje),
            CURLOPT_HTTPHEADER => array(
            'Content-Type: application/x-www-form-urlencoded',
        ),
        ));
        
        $response = curl_exec($curl);
        $err = curl_error($curl);
        curl_close($curl);
        if ($err)
        {
            // Si entra en la validación ocurrió un error durante el envío.
        } 
        else 
        {
            // El mensaje fue enviado correctamente
        }
    
        }
    }

    function asignar_fecha($code)
    {
        $data['shipping_date'] = date("Y-m-d", strtotime($this->input->post('shipping_date')));
        $this->db->where('code', $code);
        $this->db->update('sales', $data);
        
        $message = 'Ha asignado fecha de entrega al envió sobre la venta con código: '.$code;
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/envios/'), 'ver_envios', 'Envíos');
    }

    function cancel_shipping($code)
    {
        $data['shipping'] = 0;
        $this->db->where('code', $code);
        $this->db->update('sales', $data);
    }

    function completar_entrega($code)
    {
        $delivery = $this->db->get_where('delivery', array('code'=>$code))->row_array();

        $servicio = $this->db->get_where('service_transport', array('service_transport_id'=>$delivery['service_transport']))->row_array();

        $dattra['status'] = 1;
        $this->db->where('transport_id', $servicio['transport_id']);
        $this->db->update('transport', $dattra);

        $data['estado'] = 2;
        $this->db->where('code', $code);
        $this->db->update('delivery', $data);
    }

    function create_delivery()
    {
        $this->ensure_delivery_items_table();
        $moneda        = $this->get_info('moneda');
        $branch_id     = $this->session->userdata('branch_id');
        $datetime      = date('Y-m-d H:i:s');
        $sale_code     = $this->input->post('sale_code');
        $estado        = $this->input->post('estado');
        $delivery_date = $this->input->post('delivery_date');
        $origin        = $this->input->post('origin');
        $address       = trim($this->input->post('address'));
        $notes         = trim($this->input->post('notes'));
        if ($notes == '') $notes = 'Ninguna';
        $shipping_date = $this->input->post('shipping_date');

        // Viajes: nuevo formato trips[] o un solo viaje legacy
        $trips = $this->input->post('trips');
        if (!is_array($trips) || empty($trips)) {
            $trips = array(array(
                'responsable' => $this->input->post('responsable'),
                'transporte' => $this->input->post('transporte'),
                'transport_name' => $this->input->post('transport_name'),
                'transport_plate' => $this->input->post('transport_plate'),
                'delivery_code' => $this->input->post('delivery_code'),
                'new_company' => $this->input->post('new_company'),
                'company_name' => $this->input->post('company_name'),
                'list_company' => $this->input->post('list_company'),
                'cost' => $this->input->post('cost'),
                'cost_extra' => $this->input->post('cost_extra'),
                'total' => $this->input->post('total'),
                'code' => $this->input->post('code'),
                'qty' => $this->input->post('qty')
            ));
        }

        $lines = $this->get_sale_shipping_lines($sale_code);
        $remaining_map = array();
        foreach ($lines as $ln) {
            $remaining_map[(int)$ln['line_index']] = floatval($ln['remaining']);
        }

        // Validar y normalizar cantidades por viaje
        $normalized = array();
        foreach ($trips as $t) {
            $qty_map = isset($t['qty']) && is_array($t['qty']) ? $t['qty'] : array();
            $items = array();
            $has_qty = false;
            foreach ($qty_map as $line_index => $qty) {
                $qty = floatval($qty);
                if ($qty <= 0) continue;
                $line_index = (int)$line_index;
                if (!isset($remaining_map[$line_index])) continue;
                if ($qty > $remaining_map[$line_index] + 0.00001) {
                    return false; // excede restante
                }
                $remaining_map[$line_index] -= $qty;
                $has_qty = true;
                $prod_name = '';
                $prod_id = 0;
                foreach ($lines as $ln) {
                    if ((int)$ln['line_index'] === $line_index) {
                        $prod_name = $ln['product_name'];
                        $prod_id = $ln['product_id'];
                        break;
                    }
                }
                $items[] = array(
                    'line_index' => $line_index,
                    'product_id' => $prod_id,
                    'product_name' => $prod_name,
                    'amount' => $qty
                );
            }
            if (!$has_qty) continue; // viaje vacío, omitir
            if (empty($t['responsable']) || empty($t['transporte'])) {
                return false;
            }
            $t['items'] = $items;
            $t['cost'] = isset($t['cost']) ? floatval($t['cost']) : 0;
            $t['cost_extra'] = isset($t['cost_extra']) ? floatval($t['cost_extra']) : 0;
            $normalized[] = $t;
        }
        if (empty($normalized)) {
            return false;
        }

        // Flete de la venta: la suma de cost de viajes no puede superar el restante
        $freight_total = $this->sale_freight_total($sale_code);
        $freight_remaining = $this->sale_freight_remaining($sale_code);
        $freight_new = 0;
        foreach ($normalized as $t) {
            $freight_new += floatval($t['cost']);
        }
        if ($freight_total > 0 && $freight_new > $freight_remaining + 0.009) {
            $this->delivery_error = 'El flete asignado a los viajes ('.number_format($freight_new, 2, '.', ',').
                ') supera el restante de la venta ('.number_format($freight_remaining, 2, '.', ',').
                ' de '.number_format($freight_total, 2, '.', ',').').';
            return false;
        }

        $created_codes = array();
        foreach ($normalized as $trip) {
            $responsable = $trip['responsable'];
            $transporte  = $trip['transporte'];
            $cost        = isset($trip['cost']) ? floatval($trip['cost']) : 0;
            $cost_extra  = isset($trip['cost_extra']) ? floatval($trip['cost_extra']) : 0;
            $total       = isset($trip['total']) ? floatval($trip['total']) : ($cost + $cost_extra);
            if ($total <= 0) $total = $cost + $cost_extra;
            $code        = !empty($trip['code']) ? $trip['code'] : $this->getCodeEntrega();

            $datser = array();
            if ($transporte == "new_interno") {
                $dattra = array();
                $dattra['name']          = isset($trip['transport_name']) ? $trip['transport_name'] : '';
                $dattra['license_plate'] = isset($trip['transport_plate']) ? $trip['transport_plate'] : '';
                $dattra['responsable']   = $responsable;
                $dattra['branch_id']     = $branch_id;
                if ($estado == "en_ruta") $dattra['status'] = 2;
                else $dattra['status'] = 1;
                $this->db->insert('transport', $dattra);
                $datser['transport_id'] = $this->db->insert_id();
                $datser['type'] = 1;
            } elseif ($transporte == "externo") {
                $datser['code'] = isset($trip['delivery_code']) ? $trip['delivery_code'] : '';
                if (!empty($trip['new_company']) && (int)$trip['new_company'] === 1) {
                    $datcom = array('name' => isset($trip['company_name']) ? $trip['company_name'] : '');
                    $this->db->insert('delivery_company', $datcom);
                    $datser['company_id'] = $this->db->insert_id();
                } else {
                    $datser['company_id'] = isset($trip['list_company']) ? $trip['list_company'] : null;
                }
                $datser['type'] = 2;
            } else {
                $datser['transport_id'] = $transporte;
                $datser['type'] = 1;
                if ($estado == "en_ruta") {
                    $this->db->where('transport_id', $transporte)->update('transport', array('status' => 2));
                }
            }

            $detalles = 'Servicio de entrega parcial de productos (venta '.$sale_code.'), costo total: '.$moneda.number_format($total,2,'.',',').', costo inicial: '.$moneda.number_format($cost,2,'.',',').', extra: '.$moneda.number_format($cost_extra,2,'.',',').'. Nota: '.$notes;

            $datser['date']           = $delivery_date;
            $datser['payment_method'] = $origin;
            if ($origin != 0) {
                $datser['account_bank_id'] = $this->input->post('account_bank');
            } else {
                $datser['account_bank_id'] = $this->db->get_where('account_bank', array('bank_id'=>0, 'branch_id'=>$branch_id, 'status'=> 1))->row()->account_bank_id;
            }
            $datser['price']         = $total;
            $datser['place_service'] = $address;
            $datser['responsable']   = $responsable;
            $datser['details']       = $detalles;
            $this->db->insert('service_transport', $datser);
            $service_id = $this->db->insert_id();

            if ($total > 0) {
                $datexp = array();
                $datexp['date']          = $delivery_date;
                $datexp['week']          = date('W', strtotime($delivery_date));
                $datexp['month']         = date('m', strtotime($delivery_date));
                $datexp['year']          = date('Y', strtotime($delivery_date));
                $datexp['amount']        = $total;
                $datexp['responsable']   = $responsable;
                $datexp['provider']      = "Entrega de productos";
                if ($origin == 0) {
                    $datexp['origin'] = $origin;
                    $cuenta = $this->db->get_where('account_bank', array('bank_id' => 0,'branch_id' => $branch_id,'status'=> 1))->row_array();
                } else {
                    $datexp['origin'] = $this->input->post('account_bank');
                    $cuenta = $this->db->get_where('account_bank', array('account_bank_id' => $this->input->post('account_bank')))->row_array();
                }
                $datexp['saldo_inicial'] = $cuenta['current_balance'];
                $saldo = $cuenta['current_balance'] - $total;
                $datexp['nuevo_saldo'] = $saldo;
                $this->db->where('account_bank_id', $cuenta['account_bank_id'])->update('account_bank', array('current_balance' => $saldo));
                $datexp['details']         = $detalles;
                $datexp['datetime']        = $datetime;
                $datexp['admin_id']        = $this->session->userdata('login_user_id');
                $datexp['branch_id']       = $branch_id;
                $datexp['reference_id']    = $code;
                $datexp['table_reference'] = 'delivery';
                $datexp['status']          = 1;
                $this->db->insert('expense', $datexp);
            }

            $data = array();
            $data['estado'] = ($estado == "entregado") ? 2 : 1;
            $data['service_transport'] = $service_id;
            $data['code']           = $code;
            $data['sale_code']      = $sale_code;
            $data['responsable_id'] = $responsable;
            $data['branch_id']      = $branch_id;
            $data['fecha_asignada'] = $shipping_date ? date("Y-m-d", strtotime($shipping_date)) : date('Y-m-d');
            $data['fecha_entrega']  = $delivery_date;
            $data['cost']           = $cost;
            $data['cost_extra']     = $cost_extra;
            $data['total']          = $total;
            $data['address']        = $address;
            $data['notes']          = $notes;
            $data['status']         = 1;
            $this->db->insert('delivery', $data);
            $delivery_id = $this->db->insert_id();

            foreach ($trip['items'] as $it) {
                $this->db->insert('delivery_items', array(
                    'delivery_id' => $delivery_id,
                    'delivery_code' => $code,
                    'sale_code' => $sale_code,
                    'line_index' => $it['line_index'],
                    'product_id' => $it['product_id'],
                    'product_name' => $it['product_name'],
                    'amount' => $it['amount'],
                    'status' => 1
                ));
            }

            $created_codes[] = $code;
            $message = 'Ha registrado una entrega parcial con código: '.$code.' (venta '.$sale_code.')';
            $this->insert_binnacle($message);
            $this->insert_notification($message, base64_encode('admin/detalles_entrega/'.$code), 'ver_envios', 'Entregas');
        }

        $this->sync_sale_shipping_status($sale_code, $address);
        return !empty($created_codes);
    }

    function update_delivery($code)
    {
        $data['responsable_id'] = $this->input->post('responsable');
        $data['fecha_entrega']  = date("Y-m-d", strtotime($this->input->post('delivery_date')));
        $data['address']        = trim($this->input->post('address'));
        $data['notes']          = $this->input->post('notes');
        $this->db->where('code', $code);
        $this->db->update('delivery', $data);

        $delivery = $this->db->get_where('delivery', array('code'=>$code))->row_array();

        $detalles = 'Servicio de entrega de productos, con un costo total de: '.$delivery['total'].', con costo inicial de: '.$moneda.number_format($delivery['cost'],2,'.',',').', con costo extra de: '.$moneda.number_format($delivery['cost_extra'],2,'.',',').', y con anotación: '.$this->input->post('notes').'. (Editado)';
        $resp_name = $this->getName('admin', $this->input->post('responsable'));

        $transporte = $this->input->post('transporte');
        if ($transporte == "new_interno") {
            $dattra['name']          = $this->input->post('transport_name');
            $dattra['license_plate'] = $this->input->post('transport_plate');
            $dattra['responsable']   = $responsable;
            $dattra['branch_id']     = $branch_id;
            $this->db->insert('transport', $dattra);
            $datser['transport_id'] = $this->db->insert_id();
            $datser['type'] = 1;
            $datser['company_id'] = null;
        } elseif($transporte == "externo"){
            $datser['code'] = $this->input->post('delivery_code');

            if($this->input->post('new_company') == 1){
                $datcom['name'] = $this->input->post('company_name');
                $this->db->insert('delivery_company', $datcom);
                $datser['company_id'] = $this->db->insert_id();
            }
            else{
                $datser['company_id'] = $this->input->post('list_company');
            }
            $datser['type'] = 2;
            $datser['transport_id'] = null;
        } else{
            $datser['transport_id'] = $transporte;
            $datser['type'] = 1;
            $datser['company_id'] = null;
        }
        $datser['responsable']   = $this->input->post('responsable');
        $datser['date']          = date("Y-m-d", strtotime($this->input->post('delivery_date')));
        $datser['place_service'] = trim($this->input->post('address'));
        $datser['details']       = $detalles;
        $this->db->where('service_transport_id', $delivery['service_transport']);
        $this->db->update('service_transport', $datser);

        $datexp['date']        = date("Y-m-d", strtotime($this->input->post('delivery_date')));
        $datexp['responsable'] = $this->input->post('responsable');
        $datexp['details']     = $detalles;
        $this->db->where('reference_id', $code);
        $this->db->where('table_reference', 'delivery');
        $this->db->update('expense', $datexp);
        
        $message = 'Ha registrado una entrega con código: '.$code;
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/detalles_entrega/'.$code), 'ver_envios', 'Entregas_update');
    }

    function delete_delivery($code)
    {
        $branch_id = $this->session->userdata('branch_id');
        $data['estado'] = 3;
        $data['status'] = 0;
        $data['reason'] = trim($this->input->post('reason'));
        $this->db->where('code', $code);
        $this->db->update('delivery', $data);

        $delivery = $this->db->get_where('delivery', array('code'=>$code))->row_array();
        $servicio = $this->db->get_where('service_transport', array('service_transport_id'=>$delivery['service_transport']))->row_array();

        $dattra['status'] = 1;
        $this->db->where('transport_id', $servicio['transport_id']);
        $this->db->update('transport', $dattra);

        $datser['status'] = 0;
        $this->db->where('service_transport_id', $delivery['service_transport']);
        $this->db->update('service_transport', $datser);

        $datexp['status'] = 0;
        $datexp['reason'] = 'Anulación de entrega, con razón: '.trim($this->input->post('reason'));
        $this->db->where('reference_id', $code);
        $this->db->where('table_reference', 'delivery');
        $this->db->update('expense', $datexp);

        // Soft-delete de líneas del viaje
        $this->ensure_delivery_items_table();
        $this->db->where('delivery_id', $delivery['delivery_id'])->update('delivery_items', array('status' => 0));

        // Recalcular estado de envío de la venta (parcial / completo / pendiente)
        $this->sync_sale_shipping_status($delivery['sale_code']);

        $servicio = $this->db->get_where('service_transport', array('service_transport_id'=>$delivery['service_transport']))->row_array();

        if ($servicio['payment_method'] == 0) {
            $cuenta = $this->db->get_where('account_bank', array('bank_id' => 0,'branch_id' =>$branch_id, 'status'=> 1))->row_array();
        }
        else {
            $cuenta = $this->db->get_where('account_bank', array('account_bank_id' => $servicio['account_bank_id']))->row_array();
        }
        $nuevo_saldo = $cuenta['current_balance'] + $delivery['total'];
        $datacc['current_balance'] = $nuevo_saldo;

        $this->db->where('account_bank_id', $cuenta['account_bank_id']);
        $this->db->update('account_bank', $datacc);

        $message = 'Ha eliminado una entrega con código: '.$code;
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/entregas/'), 'ver_envios', 'Entregas_delete');
    }

    function add_pay($code){

        $sales_id = $this->db->get_where('sales', array('code'=>$code))->row()->sales_id;
        $total = $this->db->get_where('sales', array('code'=>$code))->row()->total;
        $total_pagado = $this->db->get_where('sales', array('code'=>$code))->row()->total_pagado;
        $datetime = date("Y-m-d H:i:s");
        $data_ct['responsable_id'] = $this->input->post('responsable');
        $data_ct['date']           = date("Y-m-d", strtotime($this->input->post('date')));
        $data_ct['sales_id']       = $sales_id;
        $data_ct['amount']         = $this->input->post('pago');
        $data_ct['method']         = $this->input->post('metodo');
        if ($data_ct['method'] != "Efectivo") {
            $data_ct['account_bank_id'] = $this->input->post('account_bank');
            $cuenta = $this->db->get_where('account_bank', array('account_bank_id' => $data_ct['account_bank_id']))->row_array();
            $data_bk['current_balance'] = $data_ct['amount'] + $cuenta['current_balance'];
            $this->db->where('account_bank_id', $data_ct['account_bank_id']);
            $this->db->update('account_bank', $data_bk);

            $data_in['origin'] = $this->input->post('account_bank');
        }
        else{
            $data_ct['account_bank_id'] = 0;
            
            $cuenta = $this->db->get_where('account_bank', array('bank_id' => 0, 'status' => 1, 'branch_id'=>$this->session->userdata('branch_id')))->row_array();
            $data_bk['current_balance'] = $data_ct['amount'] + $cuenta['current_balance'];
            $this->db->where('account_bank_id', $cuenta['account_bank_id']);
            $this->db->update('account_bank', $data_bk);

            $data_in['origin'] = 0;
        }
        $data_ct['notes']          = trim($this->input->post('notes'));
        $data_ct['datetime']       = $datetime;
        $data_ct['status']         = 1;

        $this->db->insert('credit_details', $data_ct);
        $message = 'Ha agregado un nuevo pago al crédito de la venta con código: '.$code;
        $this->insert_binnacle($message);

        $data_in['date']        = date("Y-m-d", strtotime($this->input->post('date')));
        $data_in['week']        = date("W");
        $data_in['month']       = date("m");
        $data_in['year']        = date("Y");
        $data_in['datetime']    = $datetime;
        $data_in['amount']      = $this->input->post('pago');
        $data_in['details']     = trim($this->input->post('notes'));
        $data_in['responsable'] = $this->input->post('responsable');
        $data_in['sale_ref']    = $code;
        $data_in['branch_id']   = $this->session->userdata('branch_id');
        $data_in['status']      = 1;
        $this->db->insert('income', $data_in);

        $pago_abono = floatval($this->input->post('pago'));
        if ($pago_abono > 0) {
            if ($data_ct['method'] == 'Efectivo') {
                $this->registrar_movimiento_caja('ingreso', 'abono_credito', $pago_abono, $code, 'Abono a crédito '.$code, 'Efectivo');
            } elseif ($data_ct['method'] == 'Tarjeta') {
                $this->registrar_movimiento_caja('info', 'venta_tarjeta', $pago_abono, $code, 'Abono a crédito con tarjeta '.$code, 'Tarjeta');
            } elseif ($data_ct['method'] == 'Transferencia') {
                $this->registrar_movimiento_caja('info', 'venta_transferencia', $pago_abono, $code, 'Abono a crédito por transferencia '.$code, 'Transferencia');
            }
        }
         $month = date('m');
         $year = date('Y');
         $day = date('d');
         $hoy = date('Y-m-d');
        
        
        $data['metodo'] = $data_ct['method'];
        if(($total_pagado + $this->input->post('pago')) >= $total){

            $data['total_pagado']    = $this->input->post('pago') + $total_pagado;
            $data['estado']    = 2;
            $data['credito'] = 0;//aqui me quede XD cambio 18-05-2022
            //$data['date'] = $hoy;
            //$data['day']= $day;
            //$data['month']= $month;
 
            $this->db->where('sales_id',$sales_id);
            $this->db->update('sales', $data);

        }else {
            $data['total_pagado']    = $this->input->post('pago') + $total_pagado;
            $this->db->where('sales_id',$sales_id);
            $this->db->update('sales', $data);
        }
        /*echo $total_pagado.'<br>'; 
        echo $total_pagado + $this->input->post('pago');*/
    }
    
    function add_pay_prov($code){
        log_message('error',$code);
        $shopping_id = $this->db->get_where('shopping', array('code'=>$code))->row()->shopping_id;
        log_message('error','$shopping_id'.$shopping_id);
        $total = $this->db->get_where('shopping', array('code'=>$code))->row()->total;
        $proveedores = $this->db->get_where('shopping', array('code'=>$code))->row()->provider;
        $prov = $this->db->get_where('provider', array('provider_id'=>$proveedores))->row()->name;
        $total_pagado = $this->db->get_where('shopping', array('code'=>$code))->row()->total_pagado;
        $datetime = date("Y-m-d H:i:s");
        $data_ct['responsable_id'] = $this->input->post('responsable');
        $data_ct['date']           = date("Y-m-d", strtotime($this->input->post('date')));
        $data_ct['sales_id']       = $shopping_id;
        $data_ct['amount']         = $this->input->post('pago');
        $data_ct['method']         = $this->input->post('metodo');
        $data_ct['type']         = 1;
        if ($data_ct['method'] != "Efectivo") {
            
            $data_ct['account_bank_id'] = $this->input->post('account_bank');
            $cuenta = $this->db->get_where('account_bank', array('account_bank_id' => $data_ct['account_bank_id']))->row_array();
            
            $data_bk['current_balance'] =  $cuenta['current_balance'] - $data_ct['amount'];
            $this->db->where('account_bank_id', $data_ct['account_bank_id']);
            $this->db->update('account_bank', $data_bk);
            
            $dat3['saldo_inicial'] = $cuenta['current_balance'];
            $dat3['amount'] = $data_ct['amount'];
            $saldo = $cuenta['current_balance'] - $data_ct['amount'];
            $dat3['nuevo_saldo']   = $saldo;
            $dat3['origin'] = $this->input->post('account_bank');
        }
        else{
            $data_ct['account_bank_id'] = $this->input->post('cash_id');
            
            $cuenta = $this->db->get_where('account_bank', array('account_bank_id' => $data_ct['account_bank_id']))->row_array();
            $dat3['saldo_inicial'] = $cuenta['current_balance'];
            $data_bk['current_balance'] = $cuenta['current_balance'] - $data_ct['amount'];
            $saldo = $cuenta['current_balance'] - $data_ct['amount'];
            $dat3['amount'] = $data_ct['amount'];
            $dat3['nuevo_saldo']   = $saldo;
            $this->db->where('account_bank_id', $cuenta['account_bank_id']);
            $this->db->update('account_bank', $data_bk);

            $dat3['origin'] = $this->input->post('cash_id');
        }
        $data_ct['notes']          = trim($this->input->post('notes'));
        $data_ct['datetime']       = $datetime;
        $data_ct['status']         = 1;

        $this->db->insert('credit_details', $data_ct);
        $message = 'Ha agregado un nuevo pago al crédito de la Compra con código: '.$code;
        $this->insert_binnacle($message);

            $dat3['provider']        = $prov;
            $dat3['date']            = date("Y-m-d", strtotime($this->input->post('date')));
            $dat3['responsable']     = $this->input->post('responsable');
            $dat3['details']         = trim($this->input->post('details').' '.$this->input->post('note'));
            $dat3['datetime']        = $datetime;
            $dat3['admin_id']        = $this->session->userdata('login_user_id');
            $dat3['branch_id']       = $this->session->userdata('branch_id');
            $dat3['week']            = date('W');
            $dat3['month']           = date('m');
            $dat3['year']            = date('Y');
            $dat3['reference_id']    = $this->input->post('code');
            $dat3['table_reference'] = "shopping";
            $dat3['details']         = trim($this->input->post('notes'));
            $dat3['status']       = 1;
            $md5 = str_replace(' ', '', date('Y m d H i s'));
            if($_FILES["factura_img"]["name"] != ''){
                    $dat3["factura_img"] = $md5.str_replace(' ', '', $_FILES["factura_img"]["name"]);
                    if ($_FILES["factura_img"]["type"]=='application/pdf') {
                        $dat3["factura_type"] = 'pdf';
                    }
                    else{
                        $dat3["factura_type"] = 'image';
                    }
                    move_uploaded_file($_FILES["factura_img"]["tmp_name"], 'uploads/vouchers/' . $md5.str_replace(" ", "", $_FILES["factura_img"]["name"]));
                }
            
            $this->db->insert('expense', $dat3);
            //$expense_id = $this->db->insert_id();

            if ($data_ct['method'] == 'Efectivo' && floatval($data_ct['amount']) > 0) {
                $this->registrar_movimiento_caja(
                    'egreso',
                    'compra',
                    floatval($data_ct['amount']),
                    $code,
                    'Pago a proveedor (crédito compra) '.$code,
                    'Efectivo'
                );
            }
            
            //move_uploaded_file($_FILES["factura_img"]["tmp_name"], 'uploads/vouchers/' . $md5.str_replace(" ", "", $_FILES["factura_img"]["name"]));
        
        if(($total_pagado + $this->input->post('pago')) >= $total){
            $data['total_pagado']    = $this->input->post('pago') + $total_pagado;
            $data['credito'] = 0;//aqui me quede XD cambio 18-05-2022
            $this->db->where('shopping_id',$shopping_id);
            $this->db->update('shopping', $data);

        }else {
            $data['total_pagado']    = $this->input->post('pago') + $total_pagado;
    
            $this->db->where('shopping_id',$shopping_id);
            $this->db->update('shopping', $data);
        }
        /*echo $total_pagado.'<br>'; 
        echo $total_pagado + $this->input->post('pago');*/
    }

    function cancelar_pago($id_pago, $code)
    {
        $branch_id = $this->session->userdata('branch_id');
        $pago = $this->db->get_where('credit_details', array('credit_details_id'=>$id_pago))->row_array();
        $sale = $this->db->get_where('sales', array('sales_id'=>$pago['sales_id']))->row_array();

        $data_in['status'] = 0;
        $this->db->where('sale_ref', $code);
        $this->db->where('datetime', $pago['datetime']);
        $this->db->update('income', $data_in);

        if ($pago['account_bank_id'] == 0) {
            $cuenta = $this->db->get_where('account_bank', array('bank_id' => 0, 'status' => 1, 'branch_id'=>$branch_id))->row_array();
        }
        else{
            $cuenta = $this->db->get_where('account_bank', array('account_bank_id', $pago['account_bank_id']))->row_array();
        }

        $data_ct['current_balance'] = $cuenta['current_balance'] - $pago['amount'];
        $this->db->where('account_bank_id', $cuenta['account_bank_id']);
        $this->db->update('account_bank', $data_ct);

        $data_sl['total_pagado'] = $sale['total_pagado'] - $pago['amount'];
        if ($data_sl['total_pagado'] < $sale['total']) {
            $data_sl['estado'] = 1;
        }
        $this->db->where('sales_id', $sale['sales_id']);
        $this->db->update('sales', $data_sl);

        $data['status'] = 0;
        $this->db->where('credit_details_id', $id_pago);
        $this->db->update('credit_details', $data);
    }
    
    function cancelar_pago_prov($id_pago, $code)
    {
        $branch_id = $this->session->userdata('branch_id');
        $pago = $this->db->get_where('credit_details', array('credit_details_id'=>$id_pago))->row_array();
        $shopp = $this->db->get_where('shopping', array('shopping_id'=>$pago['sales_id']))->row_array();

        $data_in['status'] = 0;
        $this->db->where('reference_id', $code);
        $this->db->where('datetime', $pago['datetime']);
        $this->db->update('expense', $data_in);

        if ($pago['account_bank_id'] == 0) {
            $cuenta = $this->db->get_where('account_bank', array('bank_id' => 0, 'status' => 1, 'branch_id'=>$branch_id))->row_array();
        }
        else{
            $cuenta = $this->db->get_where('account_bank', array('account_bank_id', $pago['account_bank_id']))->row_array();
        }

        $data_ct['current_balance'] = $cuenta['current_balance'] + $pago['amount'];
        $this->db->where('account_bank_id', $cuenta['account_bank_id']);
        $this->db->update('account_bank', $data_ct);

        $data_sl['total_pagado'] = $shopp['total_pagado'] - $pago['amount'];
        if ($data_sl['total_pagado'] < $shopp['total']) {
            $data_sl['credito'] = 1;
        }
        $this->db->where('shopping_id', $shopp['shopping_id']);
        $this->db->update('shopping', $data_sl);

        $data['status'] = 0;
        $this->db->where('credit_details_id', $id_pago);
        $this->db->update('credit_details', $data);
    }

    function delete_sale($code){
        $data['estado']    = 3;
        $this->db->where('code', $code);
        $this->db->update('sales', $data);
        
        $data2['status']    = 0;
        $this->db->where('sale_ref', $code);
        $this->db->update('income', $data2);
        
        $data3['status']    = 0;
        $data3['estado']    = 3;
        $this->db->where('activity_ref', $code);
        $this->db->where('description','Venta');
        $this->db->update('product_details', $data);

        $message = 'Ha eliminado una venta con código: '.$code;
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/ventas/'), 'ver_ventas', 'Venta_eliminada');
    }

    function sale_anulation()
    {
        $code = $this->input->post('sale_code');
        $data['estado']       = 3;
        $data['motivo']       = trim($this->input->post('reason'));
        $data['applied_date'] = date("Y-m-d H:i:s");
        $this->db->where('code', $code);
        $this->db->update('sales', $data);

        $dets = $this->db->get_where('product_details',array('activity_ref'=>$code,'estado'=>1))->result_array();
        /*foreach($dets as $row){
            $stock = $this->db->get_where('lotes', array('code' => $row['code'],'id_producto'=>$row['products_id']))->row()->existencia;
            $stock += $row['amount'];
            $this->db->where('code',$row['code']);
            $this->db->where('id_producto',$row['products_id']);
            $this->db->update('lotes',array('existencia'=>$stock));
        }*/

        $data2['status']    = 0;
        $data2['estado']    = 3;
        $this->db->where('activity_ref', $code);
        $this->db->update('product_details', $data2);

        $message = 'Ha anulado la venta con código: '.$code;
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/detalles_venta/'.$code), 'ver_anulaciones', 'Anulacion');
    }

function new_change()
{
    $code = $this->input->post('sale_code');
    $data['estado']    = 4;
    $data['motivo']    = trim($this->input->post('reason'));

    $products = $this->input->post('product');
    $amount   = $this->input->post('amount');
    $price    = $this->input->post('price');
    $discount = $this->input->post('discount');
    $sub      = $this->input->post('sub');
    $change   = $this->input->post('change');
    
    $num_products = sizeof($products);

    $producto = array();
    
    for ($i=0; $i < $num_products ; $i++) { 

        if($change[$i] == 1)
        {
            $new_producto = array('product'=>$products[$i], 'amount'=>$amount[$i], 'price'=>$price[$i], 'discount'=>$discount[$i], 'sub'=>$sub[$i] );
            array_push($producto, $new_producto);

            $total += $sub[$i];

            $data2['date']         = date('Y-m-d');
            $data2['products_id']  = $products[$i];
            $data2['user_id']      = $this->session->userdata('login_user_id');
            $data2['branch_id']    = $this->session->userdata('branch_id');
            $data2['type']         = 0;
            $data2['amount']       = $amount[$i];
            $data2['price']        = $price[$i];
            $data2['description']  = 'Cambio';
            $data2['activity_ref'] = $code;
            $data2['status']       = 1;
            
            $this->db->insert('product_details', $data2); 
            
        }
        else
        {
            $data2['status'] = 0;
            $data2['estado'] = 2;
            $this->db->where('products_id', $products[$i]);
            $this->db->where('activity_ref', $code);
            $this->db->update('product_details', $data2);
        }

    }
    $data['total']        = $total;
    $data['num_products'] = $num_products;
    $data['products']     = json_encode($producto);
    $data['applied_date'] = date("Y-m-d H:i:s");

    $this->db->where('code', $code);
    $this->db->update('sales', $data);

    $dataChange['amount'] = $total;
            
    $this->db->where('sale_ref', $code);
    $this->db->update('income', $dataChange);

    $message = 'Se ha realizado un cambio:  '.$code;
    $this->insert_binnacle($message);

    $this->insert_notification($message, base64_encode('admin/detalles_venta/'.$code), 'ver_cambios', 'Cambio');
}

    
    function get_provider()
    {   
        return $this->db->order_by('name', 'ASC')->get_where('provider', array('status'=>1));
    }

    function get_branch()
    {   
        return $this->db->get_where('branch', array('status'=>1));
    }
    

    function create_provider(){
        
        $data['name']      = $this->input->post('name');
        $data['manager']   = $this->input->post('manager');
        $data['phone']     = $this->input->post('phone');
        $data['whatsapp']  = $this->input->post('whatsapp');
        $data['email']     = $this->input->post('email');
        $data['address']   = trim($this->input->post('address'));
        $data['nit']       = str_replace('-','', $this->input->post('nit'));
        $data['detail']    = $this->input->post('detail');
        $this->db->insert('provider', $data);

        $message = 'Ha creado un nuevo proveedor denominado '.$this->input->post('name');
        $this->insert_binnacle($message);

        $this->insert_notification($message, base64_encode('admin/proveedores/'), 'proveedores', 'Usuarios');
    }

    function update_provider($ID){
            
        $data['name']      = $this->input->post('name');
        $data['manager']   = $this->input->post('manager');
        $data['phone']     = $this->input->post('phone');
        $data['whatsapp']  = $this->input->post('whatsapp');
        $data['email']     = $this->input->post('email');
        $data['address']   = trim($this->input->post('address'));
        $data['nit']       = str_replace('-','', $this->input->post('nit'));
        $data['detail']    = $this->input->post('detail');
        $this->db->where('provider_id', $ID);
        $this->db->update('provider', $data);

        $message = 'Ha actualizado a un proveedor denominado '.$this->input->post('name');
        $this->insert_binnacle($message);
    }

    function delete_provider($ID){
        $data['status']    = 0;
        $this->db->where('provider_id', $ID);
        $this->db->update('provider', $data);

        $message = 'Ha eliminado a un proveedor denominado '.$this->db->get_where('provider', array('provider_id'=>$ID))->row()->name;
        $this->insert_binnacle($message);
    }
    
    function active_provider($ID){
        $data['status']    = 1;
        $this->db->where('provider_id', $ID);
        $this->db->update('provider', $data);

        $message = 'Ha re-activado a un proveedor denominado '.$this->db->get_where('provider', array('provider_id'=>$ID))->row()->name;
        $this->insert_binnacle($message);
    }


    function create_client(){
        
        $data['name']      = $this->input->post('name');
        $data['last_name'] = $this->input->post('last_name');
        $data['phone']     = $this->input->post('phone');
        $data['telefono']  = trim((string) $this->input->post('telefono'));
        $data['type']      = $this->input->post('type');
        $data['limite']    = $this->input->post('limite');
        $dias_credito = $this->input->post('dias_credito');
        $data['dias_credito'] = ($dias_credito === '' || $dias_credito === null) ? 0 : max(0, (int) $dias_credito);
        $data['nit']       = $this->input->post('nit');
        $data['email']     = $this->input->post('email');
        $data['address']   = trim($this->input->post('address'));
        $data['branch_id'] = $this->input->post('branch');
        $data['responsable'] = $this->session->userdata('login_user_id');
        $data['date'] = date('Y-m-d H:i:s');
        $this->db->insert('client', $data);

        $message = 'Ha creado un nuevo cliente denominado '.$this->input->post('name');
        $this->insert_binnacle($message);

        $this->insert_notification($message, base64_encode('admin/clientes/'), 'clientes', 'Usuarios');
    }

    function update_client($ID){
            
        
        $data['name']      = $this->input->post('name');
        $data['last_name'] = $this->input->post('last_name');
        $data['phone']     = $this->input->post('phone');
        $data['telefono']  = trim((string) $this->input->post('telefono'));
        $data['type']      = $this->input->post('type');
        $data['limite']    = $this->input->post('limite');
        $dias_credito = $this->input->post('dias_credito');
        $data['dias_credito'] = ($dias_credito === '' || $dias_credito === null) ? 0 : max(0, (int) $dias_credito);
        $data['nit']       = str_replace('-','', $this->input->post('nit'));
        $data['email']     = $this->input->post('email');
        $data['address']   = trim($this->input->post('address'));
        $data['branch_id'] = $this->input->post('branch');   
        $this->db->where('client_id', $ID);
        $this->db->update('client', $data);

        $message = 'Ha actualizado a un cliente denominado '.$this->input->post('name');
        $this->insert_binnacle($message);
    }

    function delete_client($ID){
        $data['status']    = 0;
        $this->db->where('client_id', $ID);
        $this->db->update('client', $data);

        $message = 'Ha eliminado a un cliente denominado '.$this->db->get_where('client', array('client_id'=>$ID))->row()->name;
        $this->insert_binnacle($message);
    }
    
    function active_client($ID){
        $data['status']    = 1;
        $this->db->where('client_id', $ID);
        $this->db->update('client', $data);

        $message = 'Ha re-activado a un cliente denominado '.$this->db->get_where('client', array('client_id'=>$ID))->row()->name;
        $this->insert_binnacle($message);
    }

    function create_expense(){
        $branch_id = $this->session->userdata('branch_id');
        $md5 = str_replace(' ', '', date('Y m d H i s'));

        $data['amount'] = $this->input->post('amount');

        $data['origin'] = $this->input->post('origin');
        if ($data['origin'] == 0) {
            $cuenta = $this->db->get_where('account_bank', array('bank_id' => $data['origin'],'branch_id' => $branch_id,'status'=> 1))->row_array();
        }
        else {
            $cuenta = $this->db->get_where('account_bank', array('account_bank_id' => $data['origin']))->row_array();
        }
        $data['saldo_inicial'] = $cuenta['current_balance'];
        $saldo = $cuenta['current_balance'] - $data['amount'];
        $data2['current_balance'] = $saldo;
        $data['nuevo_saldo'] = $saldo;
        $this->db->where('account_bank_id', $cuenta['account_bank_id']);
        $this->db->update('account_bank', $data2);

        if($_FILES["factura_img"]["name"] != ''){
            $data["factura_img"] = $md5.str_replace(' ', '', $_FILES["factura_img"]["name"]);
            if ($_FILES["factura_img"]["type"]=='application/pdf') {
                $data["factura_type"] = 'pdf';
            }
            else{
                $data["factura_type"] = 'image';
            }
        }

        $data['date']        = date("Y-m-d", strtotime($this->input->post('date')));
        $data['responsable'] = $this->input->post('responsable');
        $data['provider']    = $this->input->post('provider');
        $data['details']     = $this->input->post('details');
        $data['datetime']    = date('Y-m-d H:i:s');
        $data['admin_id']    = $this->session->userdata('login_user_id');
        $data['branch_id']   = $branch_id;
        $data['status']      = 1;
        $data['week']        = date('W');
        $data['month']       = date('m');
        $data['year']        = date('Y');
        $this->db->insert('expense', $data);
        $expense_id = $this->db->insert_id();
        move_uploaded_file($_FILES["factura_img"]["tmp_name"], 'uploads/vouchers/' . $md5.str_replace(" ", "", $_FILES["factura_img"]["name"]));

        $message    = 'Ha ingresado un nuevo gasto con id: '.$expense_id.' con concepto: '.$data['details'].' y con un total de: '.$data['amount'];
        $this->insert_binnacle($message);

        $this->insert_notification($message, base64_encode('admin/egresos/'), 'ver_egresos', 'Egreso');

        // Solo afecta caja física cuando sale de efectivo (origin = 0)
        if (isset($data['origin']) && (string)$data['origin'] === '0') {
            $cat = (!empty($data['table_reference']) && $data['table_reference'] === 'shopping') ? 'compra' : 'gasto';
            $this->registrar_movimiento_caja(
                'egreso',
                $cat,
                floatval($data['amount']),
                !empty($data['reference_id']) ? $data['reference_id'] : ('EXP-'.$expense_id),
                $data['details'],
                'Efectivo'
            );
        }
    }

    function update_expense($ID)
    {
        $branch_id = $this->session->userdata('branch_id');
        $md5 = str_replace(' ', '', date('Y m d H i s'));

        if($_FILES["factura_img"]["name"] != ''){
            $img = $this->db->get_where('expense', array('expense_id' => $ID))->row()->factura_img;
            unlink('uploads/vouchers/' . $img);

            $data["factura_img"] = $md5.str_replace(' ', '', $_FILES["factura_img"]["name"]);
            if ($_FILES["factura_img"]["type"]=='application/pdf') {
                $data["factura_type"] = 'pdf';
            }
            else{
                $data["factura_type"] = 'image';
            }
        }

        $data['date'] = date("Y-m-d", strtotime($this->input->post('date')));
        $data['responsable'] = $this->input->post('responsable');
        $data['provider'] = $this->input->post('provider');
        $data['details'] = $this->input->post('details');

        if ($this->input->post('deactivate') != '1') {
            $message    = 'Ha editado un gasto con id: '.$ID.' y con fecha: '.date('Y/m/d H:i:s');
            $this->insert_binnacle($message);
            $this->insert_notification($message, base64_encode('admin/egresos/'), 'ver_egresos', 'Egreso_update');
        }
        elseif ($this->input->post('deactivate') == '1') {
            $data['status'] = 0;
            $data['reason'] = $this->input->post('reason');
            $message    = 'Ha anulado un gasto con id: '.$ID.', por concepto: '.$this->input->post('reason').' y con fecha: '.date('Y/m/d H:i:s');
            $this->insert_binnacle($message);
            $this->insert_notification($message, base64_encode('admin/egresos/'), 'ver_egresos', 'Egreso_deactivate');

            $datos = $this->db->get_where('expense', array('expense_id' => $ID))->row_array();

            if ($datos['origin'] == 0) {
                $cuenta = $this->db->get_where('account_bank', array('bank_id' => 0,'branch_id'=>$branch_id, 'status'=> 1))->row_array();
            }
            else {
                $cuenta = $this->db->get_where('account_bank', array('account_bank_id' => $datos['origin']))->row_array();
            }
            $nuevo_daldo = $cuenta['current_balance'] + $datos['amount'];
            $data2['current_balance'] = $nuevo_daldo;

            $this->db->where('account_bank_id', $cuenta['account_bank_id']);
            $this->db->update('account_bank', $data2);
        }

        $this->db->where('expense_id', $ID);
        $this->db->update('expense', $data);
        move_uploaded_file($_FILES["factura_img"]["tmp_name"], 'uploads/vouchers/' . $md5.str_replace(" ", "", $_FILES["factura_img"]["name"]));
    }

    function delete_expense($ID)
    {
        $branch_id = $this->session->userdata('branch_id');
        $data['status'] = 0;
        $data['reason'] = $this->input->post('reason');
        $message    = 'Ha anulado un gasto con id: '.$ID.' y con fecha: '.date('Y/m/d H:i:s');
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/egresos/'), 'ver_egresos', 'Egreso_delete');

        $datos = $this->db->get_where('expense', array('expense_id' => $ID))->row_array();

        if ($datos['origin'] == 0) {
            $cuenta = $this->db->get_where('account_bank', array('bank_id' => 0,'branch_id' =>$branch_id, 'status'=> 1))->row_array();
        }
        else {
            $cuenta = $this->db->get_where('account_bank', array('account_bank_id' => $datos['origin']))->row_array();
        }
        $nuevo_daldo = $cuenta['current_balance'] + $datos['amount'];
        $data2['current_balance'] = $nuevo_daldo;

        $this->db->where('account_bank_id', $cuenta['account_bank_id']);
        $this->db->update('account_bank', $data2);

        $this->db->where('expense_id', $ID);
        $this->db->update('expense', $data);
    }

    function create_payroll(){
        $branch_id = $this->session->userdata('branch_id');
        $datetime = date('Y-m-d H:i:s');

        $planilla = $this->input->post('planilla');
        if ($planilla == 'mensual') {
            $data['type'] = 1;
        }
        elseif ($planilla == 'quincenal') {
            $data['type'] = 2;
        }

        $payroll_name = $this->input->post('payroll_name');
        $data['payroll_name'] = in_array($payroll_name, array('Oficial', 'Interna', 'Bono 14', 'Aguinaldo'), true) ? $payroll_name : 'Oficial';
        $data['date_start'] = date("Y-m-d", strtotime($this->input->post('date_start')));
        $data['date_end']   = date("Y-m-d", strtotime($this->input->post('date_end')));
        $data['month_pay']  = date("Y-m", strtotime($data['date_start']));

        $data['datetime'] = $datetime;
        $data['week']     = date('W');
        $data['month']    = date('m');
        $data['year']     = date('Y');

        $employee     = $this->input->post('employee');
        $discount     = $this->input->post('discount');
        $advance      = $this->input->post('advance');
        $other_discount = $this->input->post('other_discount');
        $remuneration = $this->input->post('remuneration');
        $salary_posted = $this->input->post('salary');
        $emp_date_start = $this->input->post('emp_date_start');
        $emp_date_end   = $this->input->post('emp_date_end');
        $payment_method = $this->input->post('payment_method');
        $note         = $this->input->post('note');
        $num_empleados = sizeof($employee);
        $sueldo  = array();
        $payroll_total = 0;
        $is_bonus = in_array($data['payroll_name'], array('Bono 14', 'Aguinaldo'), true);
        $has_other_discount = in_array($data['payroll_name'], array('Oficial', 'Interna'), true);
        $allowed_payment_methods = array('Cheque', 'Electrónico', 'Efectivo');
        $bonus_min_start = null;
        $bonus_max_end = null;
        for ($i=0; $i < $num_empleados ; $i++) {
                $employee_data = $this->db->select('salary, complemento, igss_suspendido')->get_where('admin', array('admin_id' => $employee[$i]))->row();
                if (!$employee_data) {
                    continue;
                }
                $igss_manual = $this->is_employee_igss_suspended($employee_data);

                if ($is_bonus) {
                    $row_start = isset($emp_date_start[$i]) ? $emp_date_start[$i] : $data['date_start'];
                    $row_end   = isset($emp_date_end[$i]) ? $emp_date_end[$i] : $data['date_end'];
                    if ($igss_manual && isset($salary_posted[$i]) && $salary_posted[$i] !== '') {
                        $salary_value = max(0, (float) $salary_posted[$i]);
                    } else {
                        $salary_value = $this->calculate_bonus_salary($employee_data->salary, $row_start, $row_end);
                    }
                    $discount_value       = max(0, (float) (isset($discount[$i]) ? $discount[$i] : 0));
                    $advance_value        = max(0, (float) (isset($advance[$i]) ? $advance[$i] : 0));
                    $other_discount_value = 0;
                    $remuneration_value   = max(0, (float) (isset($remuneration[$i]) ? $remuneration[$i] : 0));
                    if ($bonus_min_start === null || $row_start < $bonus_min_start) {
                        $bonus_min_start = $row_start;
                    }
                    if ($bonus_max_end === null || $row_end > $bonus_max_end) {
                        $bonus_max_end = $row_end;
                    }
                } else {
                    $row_start = $data['date_start'];
                    $row_end   = $data['date_end'];
                    if ($igss_manual && isset($salary_posted[$i]) && $salary_posted[$i] !== '') {
                        $salary_value = max(0, (float) $salary_posted[$i]);
                    } else {
                        $salary_value = $this->calculate_proportional_salary($this->get_employee_base_salary($employee_data, $data['payroll_name']), $data['date_start'], $data['date_end']);
                    }
                    $discount_value       = max(0, (float) (isset($discount[$i]) ? $discount[$i] : 0));
                    $advance_value        = max(0, (float) (isset($advance[$i]) ? $advance[$i] : 0));
                    $other_discount_value = $has_other_discount ? max(0, (float) (isset($other_discount[$i]) ? $other_discount[$i] : 0)) : 0;
                    $remuneration_value   = max(0, (float) (isset($remuneration[$i]) ? $remuneration[$i] : 0));
                }
                $sub_value            = round($salary_value - $discount_value - $advance_value - $other_discount_value + $remuneration_value, 2);
                $payroll_total       += $sub_value;

                $method_value = isset($payment_method[$i]) ? $payment_method[$i] : 'Electrónico';
                if (!in_array($method_value, $allowed_payment_methods, true)) {
                    $method_value = 'Electrónico';
                }

                $new_sueldo = array(
                    'employee'       => $employee[$i],
                    'salary'         => $salary_value,
                    'discount'       => $discount_value,
                    'advance'        => $advance_value,
                    'other_discount' => $other_discount_value,
                    'remuneration'   => $remuneration_value,
                    'sub'            => $sub_value,
                    'payment_method' => $method_value,
                    'note'           => isset($note[$i]) ? $note[$i] : '',
                    'date_start'     => $row_start,
                    'date_end'       => $row_end
                );
                array_push($sueldo, $new_sueldo);
        }

        if ($is_bonus && $bonus_min_start && $bonus_max_end) {
            $data['date_start'] = $bonus_min_start;
            $data['date_end']   = $bonus_max_end;
            $data['month_pay']  = date('Y-m', strtotime($bonus_min_start));
        }
        
        $data['num_employee'] = count($sueldo);
        $data['employee']     = json_encode($sueldo);
        $data['bank']         = $this->input->post('bank');
        $data['responsable']  = $this->input->post('responsable');
        $data['branch_id']    = $branch_id;
        $data['total']        = round($payroll_total, 2);
        $this->db->insert('payroll', $data);
        $payroll_id = $this->db->insert_id();
        $data3['reference_id'] = $payroll_id;
        $data3['table_reference'] = 'payroll';

        if ($data['bank'] == 0) {
            $cuenta = $this->db->get_where('account_bank',array('bank_id'=>$data['bank'],'branch_id'=>$branch_id,'status'=> 1))->row_array();
        }
        else {
            $cuenta = $this->db->get_where('account_bank',array('account_bank_id'=>$data['bank']))->row_array();
        }
        $data3['saldo_inicial']   = $cuenta['current_balance'];
        $saldo = $cuenta['current_balance'] - $data['total'];
        $data3['nuevo_saldo']     = $saldo;
        $data2['current_balance'] = $saldo;

        $this->db->where('account_bank_id', $cuenta['account_bank_id']);
        $this->db->update('account_bank', $data2);

        $data3['provider']    = "Planillas";
        $data3['date']        = date('Y-m-d');
        $data3['week']        = date('W');
        $data3['month']       = date('m');
        $data3['year']        = date('Y');
        $data3['amount']      = $data['total'];
        $data3['responsable'] = $this->input->post('responsable');
        $data3['origin']      = $this->input->post('bank');
        $data3['details']     = $is_bonus
            ? ("Pago de ".$data['payroll_name']." período ".$data['date_start']." a ".$data['date_end'])
            : ("Pago de planillas desde ".$this->input->post('date_start')." hasta ".$this->input->post('date_end'));
        $data3['datetime']    = $datetime;
        $data3['admin_id']    = $this->session->userdata('login_user_id');
        $data3['branch_id']   = $this->session->userdata('branch_id');
        $data3['status']      = 1;
        $this->db->insert('expense', $data3);
 
        $message = $is_bonus ? ('Ha creado un pago de '.$data['payroll_name']) : 'Ha creado un nuevo pago ';
        $this->insert_binnacle($message);
        
        $notify_path = $is_bonus ? 'admin/bonos/' : 'admin/planillas/';
        $this->insert_notification($message, base64_encode($notify_path), 'planillas', $is_bonus ? $data['payroll_name'] : 'Planilla');

        return $payroll_id;
    }

    function create_overtime_payroll()
    {
        $branch_id = $this->session->userdata('branch_id');
        $datetime = date('Y-m-d H:i:s');

        $data['type'] = 2;
        $data['payroll_name'] = 'Horas extras';
        $data['date_start'] = date('Y-m-d', strtotime($this->input->post('date_start')));
        $data['date_end']   = date('Y-m-d', strtotime($this->input->post('date_end')));
        $data['month_pay']  = date('Y-m', strtotime($data['date_start']));
        $data['datetime']   = $datetime;
        $data['week']       = date('W');
        $data['month']      = date('m');
        $data['year']       = date('Y');
        $data['note']       = trim((string) $this->input->post('note'));

        $employee     = $this->input->post('employee');
        $hours        = $this->input->post('hours');
        $hour_cost    = $this->input->post('hour_cost');
        $viatico_days = $this->input->post('viatico_days');
        $viatico_cost = $this->input->post('viatico_cost');
        $row_note     = $this->input->post('row_note');

        $sueldo = array();
        $payroll_total = 0;
        $num = is_array($employee) ? count($employee) : 0;

        for ($i = 0; $i < $num; $i++) {
            $hours_value = max(0, (float) (isset($hours[$i]) ? $hours[$i] : 0));
            $hour_cost_value = max(0, (float) (isset($hour_cost[$i]) ? $hour_cost[$i] : 0));
            $viatico_days_value = max(0, (float) (isset($viatico_days[$i]) ? $viatico_days[$i] : 0));
            $viatico_cost_value = max(0, (float) (isset($viatico_cost[$i]) ? $viatico_cost[$i] : 0));

            $overtime_total = round($hours_value * $hour_cost_value, 2);
            $viatico_total = round($viatico_days_value * $viatico_cost_value, 2);
            $sub_value = round($overtime_total + $viatico_total, 2);

            if ($sub_value <= 0) {
                continue;
            }

            $payroll_total += $sub_value;
            $sueldo[] = array(
                'employee'       => $employee[$i],
                'hours'          => $hours_value,
                'hour_cost'      => $hour_cost_value,
                'overtime_total' => $overtime_total,
                'viatico_days'   => $viatico_days_value,
                'viatico_cost'   => $viatico_cost_value,
                'viatico_total'  => $viatico_total,
                'salary'         => $overtime_total,
                'discount'       => 0,
                'advance'        => 0,
                'other_discount' => 0,
                'remuneration'   => $viatico_total,
                'sub'            => $sub_value,
                'note'           => isset($row_note[$i]) ? $row_note[$i] : '',
                'date_start'     => $data['date_start'],
                'date_end'       => $data['date_end'],
            );
        }

        if (empty($sueldo) || $payroll_total <= 0) {
            return false;
        }

        $data['num_employee'] = count($sueldo);
        $data['employee']     = json_encode($sueldo);
        $data['bank']         = $this->input->post('bank');
        $data['responsable']  = $this->input->post('responsable');
        $data['branch_id']    = $branch_id;
        $data['total']        = round($payroll_total, 2);
        $this->db->insert('payroll', $data);
        $payroll_id = $this->db->insert_id();

        if ($data['bank'] == 0) {
            $cuenta = $this->db->get_where('account_bank', array('bank_id' => $data['bank'], 'branch_id' => $branch_id, 'status' => 1))->row_array();
        } else {
            $cuenta = $this->db->get_where('account_bank', array('account_bank_id' => $data['bank']))->row_array();
        }

        $data3 = array();
        $data3['reference_id']    = $payroll_id;
        $data3['table_reference'] = 'payroll';
        $data3['saldo_inicial']   = $cuenta['current_balance'];
        $saldo = $cuenta['current_balance'] - $data['total'];
        $data3['nuevo_saldo']     = $saldo;
        $data2['current_balance'] = $saldo;

        $this->db->where('account_bank_id', $cuenta['account_bank_id']);
        $this->db->update('account_bank', $data2);

        $data3['provider']    = 'Planillas';
        $data3['date']        = date('Y-m-d');
        $data3['week']        = date('W');
        $data3['month']       = date('m');
        $data3['year']        = date('Y');
        $data3['amount']      = $data['total'];
        $data3['responsable'] = $this->input->post('responsable');
        $data3['origin']      = $this->input->post('bank');
        $data3['details']     = 'Pago de horas extras y viáticos del '.$data['date_start'].' al '.$data['date_end']
            .(!empty($data['note']) ? ' - '.$data['note'] : '');
        $data3['datetime']    = $datetime;
        $data3['admin_id']    = $this->session->userdata('login_user_id');
        $data3['branch_id']   = $branch_id;
        $data3['status']      = 1;
        $this->db->insert('expense', $data3);

        $message = 'Ha creado un pago de horas extras y viáticos';
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/horas_extras/'), 'planillas', 'Horas extras');

        return $payroll_id;
    }

    function imprimir_overtime_payroll($ID)
    {
        $data = array('ID' => (int) $ID);
        $html = $this->load->view('backend/viewspdf/horas_extras.php', $data, TRUE);
        $pdfFilePath = 'Planilla_horas_extras-'.$ID.'-'.date('d/m/Y H:i:s').'.pdf';
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8', 'A4-L');
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html, 2);
        $mpdf->Output($pdfFilePath, 'I');
    }

    function calculate_vacation_worked_days($date_start, $date_end)
    {
        try {
            $start = new DateTime($date_start);
            $end   = new DateTime($date_end);
        } catch (Exception $e) {
            return 0;
        }

        if ($end < $start) {
            return 0;
        }

        // Diferencia exacta (sin +1): un año aniversario = 365 días (366 si hay bisiesto).
        // Con +1 un período 19/08/2023 → 19/08/2024 daba 367.
        return (int) $start->diff($end)->days;
    }

    function get_used_vacation_days($employee_id, $exclude_vacation_id = null)
    {
        $employee_id = (int) $employee_id;
        if ($employee_id <= 0) {
            return 0.0;
        }

        $this->db->select_sum('days');
        $this->db->from('vacations');
        $this->db->where('employee_id', $employee_id);
        $this->db->where('status', 1);
        if (!empty($exclude_vacation_id)) {
            $this->db->where('vacation_id !=', (int) $exclude_vacation_id);
        }
        $row = $this->db->get()->row();
        return $row && $row->days !== null ? (float) $row->days : 0.0;
    }

    function get_employee_vacation_history($employee_id, $exclude_vacation_id = null)
    {
        $employee_id = (int) $employee_id;
        if ($employee_id <= 0) {
            return array();
        }

        $this->db->from('vacations');
        $this->db->where('employee_id', $employee_id);
        $this->db->where('status', 1);
        if (!empty($exclude_vacation_id)) {
            $this->db->where('vacation_id !=', (int) $exclude_vacation_id);
        }
        $this->db->order_by('date_end', 'DESC');
        $this->db->order_by('vacation_id', 'DESC');
        return $this->db->get()->result_array();
    }

    function vacation_period_exists($employee_id, $date_start, $date_end, $exclude_vacation_id = null)
    {
        $employee_id = (int) $employee_id;
        if ($employee_id <= 0 || empty($date_start) || empty($date_end)) {
            return false;
        }

        $this->db->from('vacations');
        $this->db->where('employee_id', $employee_id);
        $this->db->where('date_start', $date_start);
        $this->db->where('date_end', $date_end);
        $this->db->where('status', 1);
        if (!empty($exclude_vacation_id)) {
            $this->db->where('vacation_id !=', (int) $exclude_vacation_id);
        }
        return $this->db->count_all_results() > 0;
    }

    function calculate_vacation_days($date_start, $date_end, $hiring_date = null, $employee_id = null, $exclude_vacation_id = null)
    {
        $effective_start = $date_start;
        if (!empty($hiring_date)) {
            try {
                $hiring = new DateTime($hiring_date);
                $start  = new DateTime($date_start);
                if ($hiring > $start) {
                    $effective_start = $hiring->format('Y-m-d');
                }
            } catch (Exception $e) {
                // keep original start
            }
        }

        $worked_days = $this->calculate_vacation_worked_days($effective_start, $date_end);
        if ($worked_days <= 0) {
            return 0;
        }

        // Días acumulados = (días trabajados × 15) / 365
        $accrued = round(($worked_days * 15) / 365, 3);
        $used = 0.0;
        if (!empty($employee_id)) {
            $used = $this->get_used_vacation_days($employee_id, $exclude_vacation_id);
        }

        return round(max(0, $accrued - $used), 3);
    }

    function calculate_vacation_amount($monthly_salary, $vacation_days)
    {
        $monthly_salary = max(0, (float) $monthly_salary);
        $vacation_days  = max(0, (float) $vacation_days);
        if ($monthly_salary <= 0 || $vacation_days <= 0) {
            return 0;
        }

        // Caso 2: total = días acumulados × (salario ordinario mensual / 30)
        $daily = $monthly_salary / 30;
        return round($vacation_days * $daily, 2);
    }

    function create_vacation()
    {
        $employee_id = (int) $this->input->post('employee_id');
        $date_start  = date('Y-m-d', strtotime($this->input->post('date_start')));
        $date_end    = date('Y-m-d', strtotime($this->input->post('date_end')));
        $type        = $this->input->post('type');

        if (!in_array($type, array('Gozada', 'Pagada', 'Permiso'), true)) {
            $type = 'Gozada';
        }

        $employee = $this->db->select('salary, hiring')->get_where('admin', array('admin_id' => $employee_id))->row();
        $hiring   = ($employee && !empty($employee->hiring)) ? date('Y-m-d', strtotime($employee->hiring)) : null;
        $salary   = $employee ? max(0, (float) $employee->salary) : 0;

        // Permiso especial: 1 día a cuenta de vacaciones (fecha única).
        if ($type === 'Permiso') {
            $date_end = $date_start;
        }

        if ($hiring && $date_start < $hiring) {
            $date_start = $hiring;
            if ($type === 'Permiso') {
                $date_end = $date_start;
            }
        }

        if ($this->vacation_period_exists($employee_id, $date_start, $date_end)) {
            return array(
                'ok' => false,
                'message' => 'Este empleado ya tiene un registro activo con el mismo período ('.date('d/m/Y', strtotime($date_start)).' - '.date('d/m/Y', strtotime($date_end)).').',
            );
        }

        if ($type === 'Permiso') {
            $available = $this->calculate_vacation_days(
                $hiring ? $hiring : $date_start,
                $date_start,
                $hiring,
                $employee_id
            );
            if ($available < 1) {
                return array(
                    'ok' => false,
                    'message' => 'No hay al menos 1 día disponible a cuenta de vacaciones para este permiso.',
                );
            }
            $vacation_days = 1;
            $amount = 0;
        } else {
            $vacation_days = $this->calculate_vacation_days($date_start, $date_end, $hiring, $employee_id);
            $amount = ($type === 'Pagada')
                ? $this->calculate_vacation_amount($salary, $vacation_days)
                : 0;
        }

        $data['employee_id'] = $employee_id;
        $data['date_start']  = $date_start;
        $data['date_end']    = $date_end;
        $data['days']        = $vacation_days;
        $data['type']        = $type;
        $data['amount']      = $amount;
        $data['note']        = trim((string) $this->input->post('note'));
        $data['responsable'] = (int) $this->input->post('responsable');
        $data['branch_id']   = $this->session->userdata('branch_id');
        $data['datetime']    = date('Y-m-d H:i:s');
        $data['status']      = 1;

        $this->db->insert('vacations', $data);

        $message = 'Ha registrado vacaciones '.$type.' para '.$this->getName('admin', $data['employee_id']);
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/vacaciones/'), 'vacaciones', 'Vacaciones');

        return array('ok' => true, 'message' => ($type === 'Permiso' ? 'Permiso registrado correctamente (1 día a cuenta de vacaciones).' : 'Vacación registrada correctamente.'));
    }

    function update_vacation($ID)
    {
        $employee_id = (int) $this->input->post('employee_id');
        $date_start  = date('Y-m-d', strtotime($this->input->post('date_start')));
        $date_end    = date('Y-m-d', strtotime($this->input->post('date_end')));
        $type        = $this->input->post('type');

        if (!in_array($type, array('Gozada', 'Pagada', 'Permiso'), true)) {
            $type = 'Gozada';
        }

        $employee = $this->db->select('salary, hiring')->get_where('admin', array('admin_id' => $employee_id))->row();
        $hiring   = ($employee && !empty($employee->hiring)) ? date('Y-m-d', strtotime($employee->hiring)) : null;
        $salary   = $employee ? max(0, (float) $employee->salary) : 0;

        if ($type === 'Permiso') {
            $date_end = $date_start;
        }

        if ($hiring && $date_start < $hiring) {
            $date_start = $hiring;
            if ($type === 'Permiso') {
                $date_end = $date_start;
            }
        }

        if ($this->vacation_period_exists($employee_id, $date_start, $date_end, $ID)) {
            return array(
                'ok' => false,
                'message' => 'Este empleado ya tiene otro registro activo con el mismo período ('.date('d/m/Y', strtotime($date_start)).' - '.date('d/m/Y', strtotime($date_end)).').',
            );
        }

        if ($type === 'Permiso') {
            $available = $this->calculate_vacation_days(
                $hiring ? $hiring : $date_start,
                $date_start,
                $hiring,
                $employee_id,
                $ID
            );
            if ($available < 1) {
                return array(
                    'ok' => false,
                    'message' => 'No hay al menos 1 día disponible a cuenta de vacaciones para este permiso.',
                );
            }
            $vacation_days = 1;
            $amount = 0;
        } else {
            $vacation_days = $this->calculate_vacation_days($date_start, $date_end, $hiring, $employee_id, $ID);
            $amount = ($type === 'Pagada')
                ? $this->calculate_vacation_amount($salary, $vacation_days)
                : 0;
        }

        $data['employee_id'] = $employee_id;
        $data['date_start']  = $date_start;
        $data['date_end']    = $date_end;
        $data['days']        = $vacation_days;
        $data['type']        = $type;
        $data['amount']      = $amount;
        $data['note']        = trim((string) $this->input->post('note'));
        $data['responsable'] = (int) $this->input->post('responsable');

        $this->db->where('vacation_id', $ID);
        $this->db->update('vacations', $data);

        $message = 'Ha actualizado el registro de vacaciones #'.$ID;
        $this->insert_binnacle($message);

        return array('ok' => true, 'message' => 'Vacación actualizada correctamente.');
    }

    function delete_vacation($ID)
    {
        $data['status'] = 0;
        $this->db->where('vacation_id', $ID);
        $this->db->update('vacations', $data);

        $message = 'Ha anulado el registro de vacaciones #'.$ID;
        $this->insert_binnacle($message);
    }

    function active_vacation($ID)
    {
        $data['status'] = 1;
        $this->db->where('vacation_id', $ID);
        $this->db->update('vacations', $data);

        $message = 'Ha reactivado el registro de vacaciones #'.$ID;
        $this->insert_binnacle($message);
    }

    function update_payroll($ID, $param2)
    {
        $branch_id = $this->session->userdata('branch_id');
        $bank_id        = $this->db->get_where('payroll', array('payroll_id'=>$ID))->row()->bank;
        $total_anterior = $this->db->get_where('payroll', array('payroll_id'=>$ID))->row()->total;

        if ($bank_id == 0) {
            $cuenta = $this->db->get_where('account_bank',array('bank_id'=>$bank_id,'branch_id'=>$branch_id, 'status'=> 1))->row_array();
        }
        else {
            $cuenta = $this->db->get_where('account_bank',array('account_bank_id'=>$bank_id))->row_array();
        }

        $total = ($cuenta['current_balance'] + $total_anterior) - $this->input->post('ttl-');
        $data2['current_balance'] = $total;

        $this->db->where('account_bank_id', $cuenta['account_bank_id']);
        $this->db->update('account_bank', $data2);

        $employee     = $this->input->post('employee');
        $salary       = $this->input->post('salary');
        $discount     = $this->input->post('discount');
        $advance      = $this->input->post('advance');
        $other_discount = $this->input->post('other_discount');
        $remuneration = $this->input->post('remuneration');
        $payment_method = $this->input->post('payment_method');
        $note         = $this->input->post('note');
        $sub          = $this->input->post('sub');

        $num_empleados = sizeof($employee);
        
        $sueldo  = array();
        $payroll_name_post = $this->input->post('payroll_name');
        $has_other_discount = in_array($payroll_name_post, array('Oficial', 'Interna'), true);
        $allowed_payment_methods = array('Cheque', 'Electrónico', 'Efectivo');

        for ($i=0; $i < $num_empleados ; $i++) {
                $other_discount_value = $has_other_discount ? max(0, (float) (isset($other_discount[$i]) ? $other_discount[$i] : 0)) : 0;
                $method_value = isset($payment_method[$i]) ? $payment_method[$i] : 'Electrónico';
                if (!in_array($method_value, $allowed_payment_methods, true)) {
                    $method_value = 'Electrónico';
                }
                $new_sueldo = array(
                    'employee'       => $employee[$i],
                    'salary'         => $salary[$i],
                    'discount'       => $discount[$i],
                    'advance'        => $advance[$i],
                    'other_discount' => $other_discount_value,
                    'remuneration'   => $remuneration[$i],
                    'sub'            => $sub[$i],
                    'payment_method' => $method_value,
                    'note'           => $note[$i]
                );
                array_push($sueldo, $new_sueldo);
        }
        
        $data['num_employee'] = $num_empleados;
        $data['bank']         = $this->input->post('bank');
        $data['employee']     = json_encode($sueldo);
        $data['responsable']  = $this->input->post('responsable');
        $data['total']        = $this->input->post('ttl-');
        $payroll_name         = $payroll_name_post;
        $data['payroll_name'] = in_array($payroll_name, array('Oficial', 'Interna', 'Bono 14', 'Aguinaldo'), true) ? $payroll_name : 'Oficial';

        $this->db->where('payroll_id', $ID);
        $this->db->update('payroll', $data);
        
        $data3['amount']      = $this->input->post('ttl-');
        $data3['responsable'] = $this->input->post('responsable');
        $data3['origin']      = $this->input->post('bank');
        $data3['details']     = "Pago de planillas desde ".$this->input->post('date_start')." hasta ".$this->input->post('date_end')." (Editado)";
        $this->db->where('reference_id', $ID);
        $this->db->where('table_reference', 'payroll');
        $this->db->update('expense', $data3);

        $message = 'Ha actualizado un nuevo pago ';
        $this->insert_binnacle($message);
    }
    
    function delete_payroll($ID)
    {
        $branch_id = $this->session->userdata('branch_id');
        $bank_id        = $this->db->get_where('payroll', array('payroll_id'=>$ID))->row()->bank;
        $total_anterior = $this->db->get_where('payroll', array('payroll_id'=>$ID))->row()->total;
        if ($bank_id == 0) {
            $bank_balance   = $this->db->get_where('account_bank', array('bank_id'=>$bank_id,'branch_id'=>$branch_id, 'status'=> 1))->row()->current_balance; 
        }
        else {
            $bank_balance   = $this->db->get_where('account_bank', array('account_bank_id'=>$bank_id))->row()->current_balance; 
        }
        $total = $bank_balance + $total_anterior;
        $data2['current_balance'] = $total;
        if ($bank_id == 0) {
            $this->db->where('bank_id', $bank_id);
        }
        else {
            $this->db->where('account_bank_id', $bank_id);
        }
        $this->db->update('account_bank', $data2);

        $data['status']    = 0;
        $this->db->where('payroll_id', $ID);
        $this->db->update('payroll', $data);

        $data3['status']   = 0;
        $data3['reason']   = "Anulación de planilla";
        $this->db->where('reference_id', $ID);
        $this->db->where('table_reference', 'payroll');
        $this->db->update('expense', $data3);

        $message = 'Ha eliminado una planilla con ID: '.$ID;
        $this->insert_binnacle($message);
    }
    
    function active_payroll($ID)
    {
        $branch_id = $this->session->userdata('branch_id');
        $bank_id        = $this->db->get_where('payroll', array('payroll_id'=>$ID))->row()->bank;
        $total_anterior = $this->db->get_where('payroll', array('payroll_id'=>$ID))->row()->total;
        if ($bank_id == 0) {
            $bank_balance   = $this->db->get_where('account_bank', array('bank_id'=>$bank_id,'branch_id'=>$branch_id,'status' =>1))->row()->current_balance; 
        }
        else {
            $bank_balance   = $this->db->get_where('account_bank', array('account_bank_id'=>$bank_id))->row()->current_balance; 
        }
        $total = $bank_balance - $total_anterior;
        $data2['current_balance'] = $total;
        if ($bank_id == 0) {
            $this->db->where('bank_id', $bank_id);
        }
        else{
            $this->db->where('account_bank_id', $bank_id);
        }
        $this->db->update('account_bank', $data2);

        $data['status']    = 1;
        $this->db->where('payroll_id', $ID);
        $this->db->update('payroll', $data);
        
        $data3['status']   = 1;
        $this->db->where('reference_id', $ID);
        $this->db->where('table_reference', 'payroll');
        $this->db->update('expense', $data3);

        $message = 'Ha re-activado una planilla con ID '.$ID;
        $this->insert_binnacle($message);
    }

    function create_event(){
        
        $data['date_start']  = date("Y-m-d", strtotime($this->input->post('date_start')));
        $data['date_end']    = date("Y-m-d", strtotime($this->input->post('date_end')));
        $data['time_start']  = $this->input->post('time_start');
        $data['time_end']    = $this->input->post('time_end');
        $data['title']       = $this->input->post('title');
        $data['description'] = trim($this->input->post('description'));
        $data['color']       = $this->input->post('color');
        $data['branch_id']   =  $this->session->userdata('branch_id');
        $data['view_all']    = $this->input->post('view_all');
        $this->db->insert('events', $data);

        $message = 'Ha creado un nuevo evento con el título'.$this->input->post('title');
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/calendario/'), 'calendario', 'Evento');
    }

    function update_event($ID){
        
        $data['date_start']  = date("Y-m-d", strtotime($this->input->post('date_start')));
        $data['date_end']    = date("Y-m-d", strtotime($this->input->post('date_end')));
        $data['time_start']  = $this->input->post('time_start');
        $data['time_end']    = $this->input->post('time_end');
        $data['title']       = $this->input->post('title');
        $data['description'] = trim($this->input->post('description')); 
        $data['color']       = $this->input->post('color');
        $eliminar            = $this->input->post('delete');

        $accion = '';

        if ($eliminar == '1') {
            $this->db->where('events_id', $ID);
            $this->db->delete('events');

            $message = 'Ha eliminado un evento con el título'.$this->input->post('title');
            $this->insert_binnacle($message);
            $this->insert_notification($message, base64_encode('admin/calendario/'), 'calendario', 'Evento_eliminado');
            $accion = 'delete';
        }
        else {
            $this->db->where('events_id', $ID);
            $this->db->update('events',  $data);

            $message = 'Ha actualizado un evento con el título'.$this->input->post('title');
            $this->insert_binnacle($message);
            $this->insert_notification($message, base64_encode('admin/calendario/'), 'calendario', 'Evento_update');
            $accion = 'update';
        }

        return $accion;

    }

    function update_event2($ID){
        
        $data['date_start']  = date("Y-m-d", strtotime($this->input->post('start')));
        $data['date_end']    = date("Y-m-d", strtotime($this->input->post('end')));
        $this->db->where('events_id', $ID);
        $this->db->update('events',  $data); 
    }

    function delete_event($ID){
        $data['status']    = 0;
        $this->db->where('client_id', $ID);
        $this->db->update('client', $data);

        $message = 'Ha eliminado a un cliente denominado '.$this->db->get_where('client', array('client_id'=>$ID))->row()->name;
        $this->insert_binnacle($message);
    }
    
    function active_event($ID){
        $data['status']    = 1;
        $this->db->where('client_id', $ID);
        $this->db->update('client', $data);

        $message = 'Ha re-activado a un cliente denominado '.$this->db->get_where('client', array('client_id'=>$ID))->row()->name;
        $this->insert_binnacle($message);
    }

    
    function get_mark()
    {   
        $branch_id = $this->session->userdata('branch_id');
        return $this->db->order_by('name','ASC')->get_where('mark', array('status'=>1));
    }
    

    function create_mark(){
        
        $data['name']        = $this->input->post('name');
        $data['description'] = trim($this->input->post('description'));
        $data['branch_id']   =  $this->session->userdata('branch_id');
        $this->db->insert('mark', $data);

        $message = 'Ha creado una marca llamada: '.$this->input->post('name');
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/marcas/'), 'marcas', 'Marcas');
    }

    function update_mark($ID){
        
        $data['name']        = $this->input->post('name');
        $data['description'] = trim($this->input->post('description')); 
        $this->db->where('mark_id', $ID);
        $this->db->update('mark',  $data);
        $message = 'Ha actualizado la marca: '.$this->input->post('name');
        $this->insert_binnacle($message);
    }

    function delete_mark($ID){
        $data['status'] = 0;
        $this->db->where('mark_id', $ID);
        $this->db->update('mark', $data);
        $message = 'Ha eliminado la marca:'.$this->db->get_where('mark', array('mark_id'=>$ID))->row()->name;
        $this->insert_binnacle($message);
    }

    function get_cotizaciones()
    {   
        $branch_id = $this->session->userdata('branch_id');
        return $this->db->order_by('quotes_id', 'DESC')->get_where('quotes', array('status'=>1, 'branch_id'=>$branch_id));
    }

    function create_quote(){
        $new_cliend_id = 0;
        if($this->input->post('new-client') == '1'){
            $name = explode(',',$this->input->post('c_name'));

            if(count($name) ==1){

                $dat2['name']      = $name[0];

            }elseif(count($name) == 2){
                
                $dat2['name']      = $name[0];
                $dat2['last_name'] = $name[1];
            }

            // $dat2['phone']     = $this->input->post('c_phone');
            $dat2['type']      = 2;
            $dat2['limite']    = 100;
            $dat2['nit']       = $this->input->post('nit');
            $dat2['date'] = date('Y-m-d H:i:s');
            $dat2['address']   = 'Ciudad';
            $dat2['branch_id'] = $this->session->userdata('branch_id');
            $dat2['responsable'] = $this->session->userdata('login_user_id');
            $this->db->insert('client', $dat2);
            $new_cliend_id = $this->db->insert_id();

            $message = 'Ha creado un nuevo cliente denominado '.$this->input->post('name');
            $this->insert_binnacle($message);
    
            $this->insert_notification($message, base64_encode('admin/clientes/'), 'clientes', 'Usuarios');
        }


        if($this->input->post('client_id') != 0){
            $data['client_id'] = $this->input->post('client_id');
        }else{
            $data['client_id'] = $new_cliend_id; 
        }

        $dat2['nit']         = $this->input->post('nit');
        $dat2['name']        = $this->input->post('c_name');
        $dat2['phone']       = $this->input->post('c_phone');
        $dat2['email']       = $this->input->post('c_email');
        $data['date_end']    = date("Y-m-d", strtotime($this->input->post('date_end')));
        $data['branch_id']   = $this->session->userdata('branch_id');
        $data['discount']    = $this->input->post('dsc');
        $data['total']       = $this->input->post('ttl');
        $data['responsable'] = $this->input->post('responsable');
        $data['code']        = $this->input->post('code');

        $products    = $this->input->post('product');
        $amount      = $this->input->post('amount');
        $price       = $this->input->post('price');
        $cost        = $this->input->post('cost');
        $price_my    = $this->input->post('price_my');
        $price_farma = $this->input->post('price_farma');
        $price_ferretero = $this->input->post('price_ferretero');
        $discount    = $this->input->post('discount');
        $sub         = $this->input->post('sub');
        $sub_my      = $this->input->post('sub_my');
        $sub_farma   = $this->input->post('sub_farma');
        $sub_ferretero = $this->input->post('sub_ferretero');
        
        // log_message("error", "Farma: ".sizeof($price_farma).", Sub farma: ".sizeof($sub_farma));
        // log_message("error", "Total: ".$this->input->post('ttl'));

        $num_products = sizeof($products);
        $quote =  array();

        for ($i=0; $i < $num_products; $i++) { 
            $new_quote = array('product'=>$products[$i], 'amount'=>$amount[$i], 'cost'=>$cost[$i], 'price'=>$price[$i], 'price_my'=>$price_my[$i], 'price_farma'=>$price_farma[$i], 'price_ferretero'=>(isset($price_ferretero[$i])?$price_ferretero[$i]:0), 'discount'=>$discount[$i], 'sub'=>$sub[$i], 'sub_my'=>$sub_my[$i], 'sub_farma'=>$sub_farma[$i], 'sub_ferretero'=>(isset($sub_ferretero[$i])?$sub_ferretero[$i]:0));
            array_push($quote, $new_quote);
        }

        $data['products'] = json_encode($quote);
        $data['num_products'] = $num_products;
        
        $this->db->insert('quotes', $data);
        $cot_id = $this->db->insert_id();

        $message = 'Ha creado una cotización que termina: '.$this->input->post('date_end').' con código: '.$this->input->post('code');
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/detalles_cotizacion/'.$cot_id), 'ver_cotizaciones', 'Cotizacion');

    }

    function update_quote($ID){

        $data['date_end']    = date("Y-m-d", strtotime($this->input->post('date_end')));
        $data['discount']    = $this->input->post('dsc');
        $data['total']       = $this->input->post('ttl');

        $productos   = $this->input->post('productos');
        $amount      = $this->input->post('amount');
        $cost        = $this->input->post('cost');
        $price       = $this->input->post('price');
        $price_my    = $this->input->post('price_my');
        $price_farma = $this->input->post('price_farma');
        $price_ferretero = $this->input->post('price_ferretero');
        $discount    = $this->input->post('discount');
        $sub         = $this->input->post('sub');
        $sub_my      = $this->input->post('sub_my');
        $sub_farma   = $this->input->post('sub_farma');
        $sub_ferretero = $this->input->post('sub_ferretero');

        $num_products = sizeof($productos);
        $quote =  array();

        for ($i=0; $i < $num_products ; $i++) { 
            $new_quote = array('product'=>$productos[$i], 'amount'=>$amount[$i], 'cost'=>$cost[$i], 'price'=>$price[$i], 'price_my'=>$price_my[$i], 'price_farma'=>$price_farma[$i], 'price_ferretero'=>(isset($price_ferretero[$i])?$price_ferretero[$i]:0), 'discount'=>$discount[$i], 'sub'=>$sub[$i], 'sub_my'=>$sub_my[$i], 'sub_farma'=>$sub_farma[$i], 'sub_ferretero'=>(isset($sub_ferretero[$i])?$sub_ferretero[$i]:0));
            array_push($quote, $new_quote);
        }

        $data['products'] = json_encode($quote);
        $data['num_products'] = $num_products;

        $this->db->where('quotes_id', $ID);
        $this->db->update('quotes',  $data);
        
        $message = 'Ha actualizado una cotización que termina: '.$this->input->post('date').' con código:'.$this->input->post('code');
        $this->insert_binnacle($message);
    }

    function delete_quote($ID){
        $data['status'] = 0;
        $this->db->where('quotes_id', $ID);
        $this->db->update('quotes', $data);
        $message = 'Ha eliminado la cotizacion con ID:'.$ID;
        $this->insert_binnacle($message);
    }

    function get_products($branch_id ='')
    {   
         $data = $this->db->order_by('products_id','DESC')->select('products_id,name,code')->get_where('products', array('status'=>1));
        return $data;
        
    }

    function get_product_details($products_id)
    {   
        $branch_id = $this->session->userdata('branch_id');
        return $this->db->get_where('product_details', array('status'=>1, 'products_id'=>$products_id));
    }

    function get_transfer()
    {   
        $this->db->where('branch_id', $this->session->userdata('branch_id'));
        $this->db->order_by('date','DESC');
        $this->db->order_by('product_details_id','DESC');
        return $this->db->get_where('product_details', array('description LIKE "%Traslado%"'=>null, 'status'=>1));
    }
    
    function get_transfer2()
    {   
        /* $this->db->group_start();
        $this->db->where('Desde', $this->session->userdata('branch_id'));
        $this->db->or_where('Hacia', $this->session->userdata('branch_id'));
        $this->db->group_end(); */
        $branch_id = $this->input->post('id_branch');
        $initial = $this->input->post('initial');
        $final   = $this->input->post('final');
        log_message("error", "Branch id: $branch_id, Initial: $initial, Final: $final");
        if ($initial == '') $initial = date("Y-m-01");
        if ($final == '') $final = date("Y-m-t");
        log_message("error", "Branch id: $branch_id, Initial: $initial, Final: $final");
        if ($branch_id != '') $this->db->where('Hacia', $branch_id);
        $this->db->where("DATE(date) >= DATE('$initial')", NULL, FALSE);
        $this->db->where("DATE(date) <= DATE('$final')", NULL, FALSE);
        $this->db->order_by('date','DESC');
        $this->db->order_by('id_traslado','DESC');
        return $this->db->get_where('traslado', array('status'=>1));
    }
    
    function get_transfer3($initial,$final)
    {   
        /* $this->db->group_start();
        $this->db->where('Desde', $this->session->userdata('branch_id'));
        $this->db->or_where('Hacia', $this->session->userdata('branch_id'));
        $this->db->group_end(); */
        $branch_id = $this->session->userdata('branch_id');
        //$initial = $this->input->post('initial');
        //$final   = $this->input->post('final');
        log_message("error", "Branch id: $branch_id, Initial: $initial, Final: $final");
        if ($initial == '') $initial = date("Y-m-01");
        if ($final == '') $final = date("Y-m-t");
        log_message("error", "Branch id: $branch_id, Initial: $initial, Final: $final");
        if ($branch_id != '') $this->db->where('Hacia', $branch_id);
        $this->db->where("DATE(date) >= DATE('$initial')", NULL, FALSE);
        $this->db->where("DATE(date) <= DATE('$final')", NULL, FALSE);
        $this->db->order_by('date','DESC');
        $this->db->order_by('id_traslado','DESC');
        return $this->db->get_where('traslado', array('status'=>1));
    }

    function get_product_changes($products_id)
    {   
        $branch_id = $this->session->userdata('branch_id');
        return $this->db->get_where('product_details', array('estado'=>2, 'products_id'=>$products_id));
    }

    function get_product_overrides($products_id)
    {   
        $branch_id = $this->session->userdata('branch_id');
        return $this->db->get_where('product_details', array('estado'=>3, 'products_id'=>$products_id));
    }


    function get_stock($product_id,$branch_id)
    {   
        $this->db->select_sum('amount', 'amount');
        $this->db->where('products_id',$product_id);
        $this->db->where('branch_id',$branch_id);
        $this->db->group_start();
        $this->db->where('type',1);
        $this->db->or_where('type',2);
        $this->db->group_end();
        $this->db->where('status',1);
        $stock = $this->db->get('product_details')->row()->amount;
        
        $this->db->select_sum('amount', 'amount');
        $this->db->where('products_id',$product_id);
        $this->db->where('branch_id',$branch_id);
        $this->db->group_start();
        $this->db->where('type',0);
        $this->db->or_where('type',3);
        $this->db->or_where('type',4);
        $this->db->group_end();
        $this->db->where('status',1);
        $discount = $this->db->get('product_details')->row()->amount;
        
        $total = $stock - $discount;
        
        if($total > 0)
            return $total;
        else
            return 0;
    }

    /**
     * Mapa products_id => existencia en una sucursal/bodega (una sola consulta).
     */
    function get_stocks_map($branch_id)
    {
        $sql = "SELECT products_id,
                    COALESCE(SUM(CASE WHEN type IN (1,2) AND status = 1 THEN amount ELSE 0 END), 0)
                  - COALESCE(SUM(CASE WHEN type IN (0,3,4) AND status = 1 THEN amount ELSE 0 END), 0) AS stock
                FROM product_details
                WHERE branch_id = ?
                GROUP BY products_id
                HAVING stock > 0";
        $rows = $this->db->query($sql, array((int)$branch_id))->result_array();
        $map = array();
        foreach ($rows as $row) {
            $map[(int)$row['products_id']] = floatval($row['stock']);
        }
        return $map;
    }

    /**
     * Productos unidad activos con existencia en bodega, listos para ajuste.
     */
    function get_products_for_ajuste_inventario()
    {
        $stocks = $this->get_stocks_map(0);
        if (empty($stocks)) {
            return array();
        }

        $ids = array_keys($stocks);
        $this->db->select('products_id, name, code, price, farma, precio_mayorista, precio_ferretero, cost');
        $this->db->where('status', 1);
        $this->db->where('presentation', 'Unidad');
        $this->db->where_in('products_id', $ids);
        $this->db->order_by('code', 'ASC');
        $products = $this->db->get('products')->result_array();

        $list = array();
        foreach ($products as $pp) {
            $pid = (int)$pp['products_id'];
            if (!isset($stocks[$pid]) || $stocks[$pid] <= 0) {
                continue;
            }
            $pp['stock'] = $stocks[$pid];
            $list[] = $pp;
        }
        return $list;
    }

    function getCodeConteo()
    {
        return 'CNT'.strtoupper(substr(str_shuffle('0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ'), 0, 5));
    }

    function ensure_inventario_conteo_tables()
    {
        if (!$this->db->table_exists('inventario_conteo')) {
            $this->db->query("CREATE TABLE `inventario_conteo` (
                `conteo_id` INT(11) NOT NULL AUTO_INCREMENT,
                `code` VARCHAR(40) NOT NULL,
                `branch_id` INT(11) NOT NULL DEFAULT 0,
                `scope_type` VARCHAR(20) NOT NULL DEFAULT 'all',
                `scope_id` INT(11) NULL DEFAULT NULL,
                `scope_label` VARCHAR(191) NULL DEFAULT NULL,
                `notes` TEXT NULL,
                `status` TINYINT(4) NOT NULL DEFAULT 1,
                `created_by` INT(11) NOT NULL DEFAULT 0,
                `authorized_by` INT(11) NULL DEFAULT NULL,
                `authorized_at` DATETIME NULL DEFAULT NULL,
                `date` DATE NOT NULL,
                `datetime` DATETIME NOT NULL,
                `num_products` INT(11) NOT NULL DEFAULT 0,
                `diff_count` INT(11) NOT NULL DEFAULT 0,
                `sale_code` VARCHAR(40) NULL DEFAULT NULL,
                PRIMARY KEY (`conteo_id`),
                UNIQUE KEY `uk_conteo_code` (`code`),
                KEY `idx_conteo_status` (`status`),
                KEY `idx_conteo_branch` (`branch_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        }
        if (!$this->db->table_exists('inventario_conteo_detalle')) {
            $this->db->query("CREATE TABLE `inventario_conteo_detalle` (
                `detalle_id` INT(11) NOT NULL AUTO_INCREMENT,
                `conteo_id` INT(11) NOT NULL,
                `products_id` INT(11) NOT NULL,
                `stock_sistema` DECIMAL(14,4) NOT NULL DEFAULT 0,
                `stock_contado` DECIMAL(14,4) NULL DEFAULT NULL,
                `diferencia` DECIMAL(14,4) NOT NULL DEFAULT 0,
                `counted` TINYINT(1) NOT NULL DEFAULT 0,
                `notes` VARCHAR(255) NULL DEFAULT NULL,
                PRIMARY KEY (`detalle_id`),
                KEY `idx_conteo_det_conteo` (`conteo_id`),
                KEY `idx_conteo_det_prod` (`products_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        }
        if ($this->db->table_exists('inventario_conteo') && !$this->db->field_exists('sale_code', 'inventario_conteo')) {
            $this->db->query("ALTER TABLE `inventario_conteo` ADD COLUMN `sale_code` VARCHAR(40) NULL DEFAULT NULL AFTER `diff_count`");
        }
    }

    /**
     * Stock map sin filtrar stock>0 (incluye ceros implícitos al cruzar con productos).
     */
    function get_stocks_map_all($branch_id)
    {
        $sql = "SELECT products_id,
                    COALESCE(SUM(CASE WHEN type IN (1,2) AND status = 1 THEN amount ELSE 0 END), 0)
                  - COALESCE(SUM(CASE WHEN type IN (0,3,4) AND status = 1 THEN amount ELSE 0 END), 0) AS stock
                FROM product_details
                WHERE branch_id = ?
                GROUP BY products_id";
        $rows = $this->db->query($sql, array((int)$branch_id))->result_array();
        $map = array();
        foreach ($rows as $row) {
            $map[(int)$row['products_id']] = floatval($row['stock']);
        }
        return $map;
    }

    function get_products_for_conteo($scope_type = 'all', $scope_id = 0, $branch_id = 0)
    {
        $stocks = $this->get_stocks_map_all($branch_id);
        $this->db->select('products_id, name, code, category, provider, cost, presentation');
        $this->db->where('status', 1);
        $this->db->where('presentation', 'Unidad');
        $scope_type = strtolower(trim((string)$scope_type));
        $scope_id = (int)$scope_id;
        if ($scope_type === 'category' && $scope_id > 0) {
            $this->db->where('category', $scope_id);
        } elseif ($scope_type === 'provider' && $scope_id > 0) {
            $this->db->where('provider', $scope_id);
        }
        $this->db->order_by('code', 'ASC');
        $products = $this->db->get('products')->result_array();
        $list = array();
        foreach ($products as $pp) {
            $pid = (int)$pp['products_id'];
            $pp['stock'] = isset($stocks[$pid]) ? floatval($stocks[$pid]) : 0;
            if ($pp['stock'] < 0) $pp['stock'] = 0;
            $list[] = $pp;
        }
        return $list;
    }

    function get_conteos($limit = 100)
    {
        $this->ensure_inventario_conteo_tables();
        return $this->db->order_by('conteo_id', 'DESC')
            ->limit((int)$limit)
            ->get('inventario_conteo')
            ->result_array();
    }

    function get_conteo_by_code($code)
    {
        $this->ensure_inventario_conteo_tables();
        return $this->db->get_where('inventario_conteo', array('code' => $code))->row();
    }

    function get_conteo_detalle($conteo_id)
    {
        $this->ensure_inventario_conteo_tables();
        $this->db->select('d.*, p.name AS product_name, p.code AS product_code, p.price AS product_price, p.cost AS product_cost');
        $this->db->from('inventario_conteo_detalle d');
        $this->db->join('products p', 'p.products_id = d.products_id', 'left');
        $this->db->where('d.conteo_id', (int)$conteo_id);
        $this->db->order_by('p.code', 'ASC');
        return $this->db->get()->result_array();
    }

    function create_inventario_conteo()
    {
        $this->ensure_inventario_conteo_tables();
        $scope_type = strtolower(trim((string)$this->input->post('scope_type')));
        if (!in_array($scope_type, array('all', 'category', 'provider'), true)) {
            return array('error' => 'Ámbito de conteo inválido.');
        }
        $scope_id = (int)$this->input->post('scope_id');
        if ($scope_type !== 'all' && $scope_id <= 0) {
            return array('error' => 'Selecciona categoría o proveedor.');
        }

        $branch_id = 0; // bodega (mismo criterio que ajuste actual)
        $label = 'Todo el inventario';
        if ($scope_type === 'category') {
            $cat = $this->db->get_where('categories', array('category_id' => $scope_id))->row();
            if (!$cat) return array('error' => 'Categoría no encontrada.');
            $label = 'Categoría: '.$cat->name;
        } elseif ($scope_type === 'provider') {
            $prov = $this->db->get_where('provider', array('provider_id' => $scope_id))->row();
            if (!$prov) return array('error' => 'Proveedor no encontrado.');
            $label = 'Proveedor: '.$prov->name;
        }

        $products = $this->get_products_for_conteo($scope_type, $scope_id, $branch_id);
        if (empty($products)) {
            return array('error' => 'No hay productos para ese ámbito.');
        }

        $code = $this->getCodeConteo();
        while ($this->db->get_where('inventario_conteo', array('code' => $code))->num_rows() > 0) {
            $code = $this->getCodeConteo();
        }

        $header = array(
            'code' => $code,
            'branch_id' => $branch_id,
            'scope_type' => $scope_type,
            'scope_id' => ($scope_type === 'all') ? null : $scope_id,
            'scope_label' => $label,
            'notes' => trim((string)$this->input->post('notes')),
            'status' => 1,
            'created_by' => (int)$this->session->userdata('login_user_id'),
            'date' => date('Y-m-d'),
            'datetime' => date('Y-m-d H:i:s'),
            'num_products' => count($products),
            'diff_count' => 0
        );
        $this->db->insert('inventario_conteo', $header);
        $conteo_id = (int)$this->db->insert_id();

        foreach ($products as $pp) {
            $this->db->insert('inventario_conteo_detalle', array(
                'conteo_id' => $conteo_id,
                'products_id' => (int)$pp['products_id'],
                'stock_sistema' => floatval($pp['stock']),
                'stock_contado' => null,
                'diferencia' => 0,
                'counted' => 0,
                'notes' => null
            ));
        }

        $message = 'Creó conteo de inventario '.$code.' ('.$label.')';
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/ajuste_inventario/detalle/'.$code), 'inventario', 'Conteo');

        return array('code' => $code, 'conteo_id' => $conteo_id);
    }

    function save_inventario_conteo($code)
    {
        $this->ensure_inventario_conteo_tables();
        $header = $this->get_conteo_by_code($code);
        if (!$header || !in_array((int)$header->status, array(1, 2), true)) {
            return array('error' => 'El conteo no se puede editar.');
        }

        $detalle_ids = $this->input->post('detalle_id');
        $contados = $this->input->post('stock_contado');
        $notes = $this->input->post('det_notes');
        if (!is_array($detalle_ids)) {
            return array('error' => 'Sin líneas para guardar.');
        }

        $diff_count = 0;
        $n = count($detalle_ids);
        for ($i = 0; $i < $n; $i++) {
            $did = (int)$detalle_ids[$i];
            $row = $this->db->get_where('inventario_conteo_detalle', array(
                'detalle_id' => $did,
                'conteo_id' => (int)$header->conteo_id
            ))->row();
            if (!$row) continue;

            $raw = isset($contados[$i]) ? trim((string)$contados[$i]) : '';
            if ($raw === '') {
                $upd = array(
                    'stock_contado' => null,
                    'diferencia' => 0,
                    'counted' => 0,
                    'notes' => isset($notes[$i]) ? substr(trim((string)$notes[$i]), 0, 255) : null
                );
            } else {
                $contado = max(0, floatval($raw));
                $diff = round($contado - floatval($row->stock_sistema), 4);
                if (abs($diff) > 0.0001) $diff_count++;
                $upd = array(
                    'stock_contado' => $contado,
                    'diferencia' => $diff,
                    'counted' => 1,
                    'notes' => isset($notes[$i]) ? substr(trim((string)$notes[$i]), 0, 255) : null
                );
            }
            $this->db->where('detalle_id', $did);
            $this->db->update('inventario_conteo_detalle', $upd);
        }

        $this->db->where('conteo_id', (int)$header->conteo_id);
        $this->db->update('inventario_conteo', array(
            'diff_count' => $diff_count,
            'notes' => trim((string)$this->input->post('notes'))
        ));

        return array('ok' => true, 'diff_count' => $diff_count);
    }

    function enviar_inventario_conteo($code)
    {
        $save = $this->save_inventario_conteo($code);
        if (!empty($save['error'])) return $save;

        $header = $this->get_conteo_by_code($code);
        if (!$header || (int)$header->status !== 1) {
            return array('error' => 'Solo se puede enviar un conteo en borrador.');
        }

        $pending = $this->db->where('conteo_id', (int)$header->conteo_id)
            ->where('counted', 0)
            ->count_all_results('inventario_conteo_detalle');
        if ($pending > 0) {
            return array('error' => 'Hay '.$pending.' productos sin contar. Completa el conteo antes de enviar.');
        }

        $this->db->where('conteo_id', (int)$header->conteo_id);
        $this->db->update('inventario_conteo', array('status' => 2));

        $message = 'Envió conteo '.$code.' a autorización';
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/ajuste_inventario/detalle/'.$code), 'inventario', 'Conteo');

        return array('ok' => true);
    }

    function anular_inventario_conteo($code)
    {
        $header = $this->get_conteo_by_code($code);
        if (!$header || (int)$header->status === 3) {
            return array('error' => 'No se puede anular este conteo.');
        }
        $this->db->where('conteo_id', (int)$header->conteo_id);
        $this->db->update('inventario_conteo', array('status' => 0));
        $message = 'Anuló conteo de inventario '.$code;
        $this->insert_binnacle($message);
        return array('ok' => true);
    }

    /**
     * Autoriza y aplica diferencias al inventario (bodega).
     * diferencia = contado - sistema
     * >0 entrada type=2; <0 salida type=0
     */
    function autorizar_inventario_conteo($code)
    {
        $this->ensure_inventario_conteo_tables();
        if ((int)$this->session->userdata('login_user_type') !== 1) {
            return array('error' => 'Solo un administrador puede autorizar el conteo.');
        }

        $header = $this->get_conteo_by_code($code);
        if (!$header || (int)$header->status !== 2) {
            return array('error' => 'El conteo debe estar pendiente de autorización.');
        }

        $detalles = $this->get_conteo_detalle($header->conteo_id);
        $user_id = (int)$this->session->userdata('login_user_id');
        $date = date('Y-m-d');
        $applied = 0;

        foreach ($detalles as $d) {
            if (!(int)$d['counted']) continue;
            $diff = floatval($d['diferencia']);
            if (abs($diff) < 0.0001) continue;

            $pid = (int)$d['products_id'];
            $prod = $this->db->get_where('products', array('products_id' => $pid))->row();
            if (!$prod) continue;

            $amount = abs($diff);
            $dat2 = array(
                'date' => $date,
                'products_id' => $pid,
                'user_id' => $user_id,
                'branch_id' => (int)$header->branch_id,
                'amount' => $amount,
                'provider' => isset($prod->provider) ? $prod->provider : 0,
                'cost' => isset($prod->cost) ? $prod->cost : 0,
                'price' => 0,
                'description' => 'Conteo inventario '.$code,
                'activity_ref' => $code,
                'products_id_2' => 0,
                'iva' => empty($prod->iva) ? 0 : 1,
                'status' => 1,
                'code' => ''
            );

            if ($diff < 0) {
                // Faltante: salida
                $dat2['type'] = 0;
                $lote = $this->db->order_by('lote_id', 'ASC')
                    ->get_where('lotes', array('id_producto' => $pid, 'branch_id' => (int)$header->branch_id, 'existencia >' => 0))
                    ->row_array();
                $dat2['code'] = $lote ? $lote['code'] : '';
            } else {
                // Sobrante: entrada
                $dat2['type'] = 2;
            }

            $this->db->insert('product_details', $dat2);
            $this->alerta_stock($pid);
            $applied++;
        }

        $this->db->where('conteo_id', (int)$header->conteo_id);
        $this->db->update('inventario_conteo', array(
            'status' => 3,
            'authorized_by' => $user_id,
            'authorized_at' => date('Y-m-d H:i:s'),
            'diff_count' => $applied
        ));

        $message = 'Autorizó y aplicó conteo '.$code.' ('.$applied.' ajustes)';
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/ajuste_inventario/detalle/'.$code), 'inventario', 'Conteo');

        return array('ok' => true, 'applied' => $applied);
    }

    /**
     * Genera venta (para FEL) con los faltantes del conteo.
     * No vuelve a descontar inventario: el stock ya se ajustó al autorizar.
     */
    function facturar_inventario_conteo($code)
    {
        $this->ensure_inventario_conteo_tables();
        $header = $this->get_conteo_by_code($code);
        if (!$header || (int)$header->status !== 3) {
            return array('error' => 'Solo se puede facturar un conteo ya aplicado.');
        }
        if (!empty($header->sale_code)) {
            return array('error' => 'Este conteo ya tiene venta '.$header->sale_code.'.', 'sale_code' => $header->sale_code);
        }

        $detalles = $this->get_conteo_detalle($header->conteo_id);
        $responsable = (int)$this->session->userdata('login_user_id');
        $branch_id = (int)$this->session->userdata('branch_id');
        $name_res = $this->getName('admin', $responsable);

        $client_id = (int)$this->input->post('client_id');
        $cliente = null;
        $cliente_type = 2;
        if ($client_id > 0) {
            $cliente = $this->db->get_where('client', array('client_id' => $client_id))->row();
            if ($cliente) $cliente_type = (int)$cliente->type;
        }

        // Receptor editable (CF por defecto, se puede cambiar)
        $nit_post = trim((string)$this->input->post('nit'));
        $name_post = trim((string)$this->input->post('name'));
        $phone_post = trim((string)$this->input->post('phone'));
        $address_post = trim((string)$this->input->post('address'));
        $cui_post = ((int)$this->input->post('cui') === 1) ? 1 : 0;

        if ($nit_post === '') {
            $nit_post = ($cliente && !empty($cliente->nit)) ? $cliente->nit : 'CF';
        }
        $nit_post = str_replace(array('-', ' '), '', $nit_post);
        if (strcasecmp($nit_post, 'C/F') === 0 || strcasecmp($nit_post, 'CF') === 0 || $nit_post === '') {
            $nit_post = 'CF';
        }

        if ($name_post === '') {
            if ($cliente) {
                $name_post = trim($cliente->name.(isset($cliente->last_name) ? ', '.$cliente->last_name : ''));
            } else {
                $name_post = 'Consumidor Final';
            }
        }
        if ($phone_post === '' && $cliente && !empty($cliente->phone)) {
            $phone_post = $cliente->phone;
        }
        if ($address_post === '') {
            $address_post = ($cliente && !empty($cliente->address)) ? $cliente->address : 'Ciudad';
        }

        $producto = array();
        $total = 0;
        $num_products = 0;

        foreach ($detalles as $d) {
            if (!(int)$d['counted']) continue;
            $diff = floatval($d['diferencia']);
            // Solo faltantes (contado < sistema)
            if ($diff >= -0.0001) continue;

            $pid = (int)$d['products_id'];
            $prod = $this->db->get_where('products', array('products_id' => $pid))->row();
            if (!$prod) continue;

            $qty = abs($diff);
            $price = floatval($prod->price);
            if ($price <= 0 && isset($prod->cost)) {
                $price = floatval($prod->cost);
            }
            $sub = round($qty * $price, 2);
            $iva = empty($prod->iva) ? 0 : 1;
            $price_my = isset($prod->precio_mayorista) ? floatval($prod->precio_mayorista) : $price;
            $price_farma = isset($prod->farma) ? floatval($prod->farma) : $price;
            $price_ferr = isset($prod->precio_ferretero) ? floatval($prod->precio_ferretero) : $price;

            $producto[] = array(
                'product' => $pid,
                'amount' => $qty,
                'price' => $price,
                'cost' => isset($prod->cost) ? floatval($prod->cost) : 0,
                'price_my' => $price_my,
                'price_farma' => $price_farma,
                'price_ferretero' => $price_ferr,
                'discount' => 0,
                'flete' => 0,
                'sub' => $sub,
                'sub_my' => round($qty * $price_my, 2),
                'sub_farma' => round($qty * $price_farma, 2),
                'sub_ferretero' => round($qty * $price_ferr, 2),
                'iva' => $iva
            );
            $total += $sub;
            $num_products++;
        }

        if ($num_products === 0) {
            return array('error' => 'No hay faltantes para facturar en este conteo.');
        }

        $sale_code = $this->getCodeVenta();
        while ($this->db->get_where('sales', array('code' => $sale_code))->num_rows() > 0) {
            $sale_code = $this->getCodeVenta();
        }

        $data = array(
            'responsable' => $responsable,
            'name_res' => $name_res,
            'branch_id' => $branch_id,
            'code' => $sale_code,
            'sala' => 0,
            'day' => date('d'),
            'week' => date('W'),
            'month' => date('m'),
            'year' => date('Y'),
            'date' => date('Y-m-d'),
            'time' => date('H:i:s'),
            'my' => $cliente_type,
            'num_products' => $num_products,
            'products' => json_encode($producto),
            'total' => round($total, 2),
            'metodo' => 'Efectivo',
            'total_pagado' => round($total, 2),
            'cambio' => 0,
            'credito' => 0,
            'estado' => 2,
            'type' => $cliente_type,
            'client_id' => $client_id > 0 ? $client_id : 0,
            'name' => $name_post,
            'nit' => $nit_post,
            'phone' => $phone_post,
            'address' => $address_post,
            'factura' => 1,
            'details' => 'Factura FEL por faltantes de conteo '.$code,
            'FEL' => 0,
            'cui' => $cui_post
        );

        $this->db->insert('sales', $data);

        $this->db->where('conteo_id', (int)$header->conteo_id);
        $this->db->update('inventario_conteo', array('sale_code' => $sale_code));

        $message = 'Generó venta '.$sale_code.' para FEL del conteo '.$code;
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/detalles_venta/'.$sale_code), 'ver_ventas', 'Ventas_update');

        return array('ok' => true, 'sale_code' => $sale_code, 'total' => $data['total'], 'num_products' => $num_products);
    }

    /**
     * Actualiza datos del receptor (NIT/CF/nombre) de la venta ligada al conteo,
     * solo si aún no está certificada FEL.
     */
    function update_receptor_venta_conteo($code)
    {
        $this->ensure_inventario_conteo_tables();
        $header = $this->get_conteo_by_code($code);
        if (!$header || empty($header->sale_code)) {
            return array('error' => 'Este conteo no tiene venta asociada.');
        }

        $sale = $this->db->get_where('sales', array('code' => $header->sale_code))->row();
        if (!$sale) {
            return array('error' => 'Venta no encontrada.');
        }
        if ((int)$sale->FEL === 1) {
            return array('error' => 'La venta ya está certificada FEL; no se puede cambiar el receptor.');
        }

        $client_id = (int)$this->input->post('client_id');
        $nit_post = trim((string)$this->input->post('nit'));
        $name_post = trim((string)$this->input->post('name'));
        $phone_post = trim((string)$this->input->post('phone'));
        $address_post = trim((string)$this->input->post('address'));
        $cui_post = ((int)$this->input->post('cui') === 1) ? 1 : 0;

        if ($nit_post === '') $nit_post = 'CF';
        $nit_post = str_replace(array('-', ' '), '', $nit_post);
        if (strcasecmp($nit_post, 'C/F') === 0 || $nit_post === '') $nit_post = 'CF';
        if ($name_post === '') $name_post = 'Consumidor Final';
        if ($address_post === '') $address_post = 'Ciudad';

        $upd = array(
            'client_id' => $client_id > 0 ? $client_id : 0,
            'nit' => $nit_post,
            'name' => $name_post,
            'phone' => $phone_post,
            'address' => $address_post,
            'cui' => $cui_post
        );
        $this->db->where('code', $header->sale_code);
        $this->db->update('sales', $upd);

        $this->insert_binnacle('Actualizó receptor de venta '.$header->sale_code.' (conteo '.$code.')');
        return array('ok' => true, 'sale_code' => $header->sale_code);
    }

    /** Stock total del producto en todas las sucursales/bodega (antes de una compra). */
    function get_total_stock($product_id)
    {
        $this->db->select_sum('amount', 'amount');
        $this->db->where('products_id', $product_id);
        $this->db->group_start();
        $this->db->where('type', 1);
        $this->db->or_where('type', 2);
        $this->db->group_end();
        $this->db->where('status', 1);
        $stock = $this->db->get('product_details')->row()->amount;

        $this->db->select_sum('amount', 'amount');
        $this->db->where('products_id', $product_id);
        $this->db->group_start();
        $this->db->where('type', 0);
        $this->db->or_where('type', 3);
        $this->db->or_where('type', 4);
        $this->db->group_end();
        $this->db->where('status', 1);
        $discount = $this->db->get('product_details')->row()->amount;

        $total = floatval($stock) - floatval($discount);
        return $total > 0 ? $total : 0;
    }

    /**
     * Costo promedio ponderado:
     * (existencia_actual * costo_actual + cantidad_compra * costo_compra) / (existencia_actual + cantidad_compra)
     */
    function calculate_weighted_average_cost($stock_before, $current_cost, $purchase_qty, $purchase_cost)
    {
        $stock_before  = floatval($stock_before);
        $current_cost  = floatval($current_cost);
        $purchase_qty  = floatval($purchase_qty);
        $purchase_cost = floatval($purchase_cost);

        if ($purchase_qty <= 0) {
            return round($current_cost, 4);
        }
        if ($stock_before <= 0) {
            return round($purchase_cost, 4);
        }
        return round(
            ($stock_before * $current_cost + $purchase_qty * $purchase_cost) / ($stock_before + $purchase_qty),
            4
        );
    }

    /**
     * Actualiza products.cost (y caja/matriz relacionadas) con costo promedio ponderado.
     * Debe llamarse con el stock ANTES de registrar el ingreso de la compra.
     */
    function apply_weighted_average_product_cost($purchased_product_id, $unit_product_id, $purchase_qty_units, $purchase_unit_cost, $is_caja = false, $cnt_prod_matriz = 0)
    {
        $prod = $this->db->get_where('products', array('products_id' => $unit_product_id))->row();
        if (!$prod) {
            return floatval($purchase_unit_cost);
        }

        $stock_before = $this->get_total_stock($unit_product_id);
        $new_cost = $this->calculate_weighted_average_cost(
            $stock_before,
            $prod->cost,
            $purchase_qty_units,
            $purchase_unit_cost
        );

        return $this->save_product_average_cost(
            $unit_product_id,
            $purchased_product_id,
            $new_cost,
            $is_caja,
            $cnt_prod_matriz
        );
    }

    /**
     * Costo promedio ponderado según lotes con existencia:
     * SUM(existencia * precio) / SUM(existencia)
     * Incluye la compra recién registrada si ya se insertó el lote.
     */
    function recalculate_product_average_cost_from_lotes($unit_product_id, $purchased_product_id = null, $is_caja = false, $cnt_prod_matriz = 0, $fallback_cost = null)
    {
        $this->db->select('SUM(existencia * precio) AS total_value, SUM(existencia) AS total_quantity', false);
        $this->db->where('id_producto', $unit_product_id);
        $this->db->where('existencia >', 0);
        $result = $this->db->get('lotes')->row();

        if ($result && floatval($result->total_quantity) > 0) {
            $new_cost = floatval($result->total_value) / floatval($result->total_quantity);
        } elseif ($fallback_cost !== null && $fallback_cost !== '') {
            $new_cost = floatval($fallback_cost);
        } else {
            $prod = $this->db->get_where('products', array('products_id' => $unit_product_id))->row();
            $new_cost = $prod ? floatval($prod->cost) : 0;
        }

        return $this->save_product_average_cost(
            $unit_product_id,
            $purchased_product_id ? $purchased_product_id : $unit_product_id,
            $new_cost,
            $is_caja,
            $cnt_prod_matriz
        );
    }

    function save_product_average_cost($unit_product_id, $purchased_product_id, $new_cost, $is_caja = false, $cnt_prod_matriz = 0)
    {
        $new_cost = round(floatval($new_cost), 4);

        if ($is_caja) {
            $this->db->where('products_id', $unit_product_id);
            $this->db->update('products', array('cost' => $new_cost));
            $this->db->where('products_id', $purchased_product_id);
            $this->db->update('products', array('cost' => $new_cost * floatval($cnt_prod_matriz)));
        } else {
            $this->db->where('products_id', $purchased_product_id);
            $this->db->update('products', array('cost' => $new_cost));
            $caja = $this->db->get_where('products', array('id_prod_matriz' => $unit_product_id, 'status' => 1));
            if ($caja->num_rows() > 0) {
                $this->db->where('products_id', $caja->row()->products_id);
                $this->db->update('products', array(
                    'cost' => $new_cost * floatval($caja->row()->cnt_prod_matriz)
                ));
            }
        }

        return $new_cost;
    }
    
    
    function get_stock_inventario($product_id,$branch_id)
    {   
        $this->db->select_sum('amount', 'amount');
        $this->db->where('products_id',$product_id);
        $this->db->where('branch_id',$branch_id);
        $this->db->group_start();
        $this->db->where('type',1);
        $this->db->or_where('type',2);
        $this->db->group_end();
        $this->db->where('status',1);
        $stock = $this->db->get('product_details')->row()->amount;
        
        $this->db->select_sum('amount', 'amount');
        $this->db->where('products_id',$product_id);
        $this->db->where('branch_id',$branch_id);
        $this->db->group_start();
        $this->db->where('type',0);
        $this->db->or_where('type',3);
        $this->db->or_where('type',4);
        $this->db->group_end();
        $this->db->where('status',1);
        $discount = $this->db->get('product_details')->row()->amount;

        $total = $stock - $discount;
        if($total > 0)
            return $total;
        else
            return 0;
    }

    function last_price($product_id, $branch_id = '')
    {
        /*if ($branch_id == '') {
            $this->db->select('price');
            $this->db->where('products_id',$product_id);
            $this->db->group_start();
            $this->db->where('type',1);
            $this->db->or_where('type',2);
            $this->db->group_end();
            $this->db->where('status',1);
            $this->db->order_by('product_details_id', 'DESC');
            $this->db->limit(1);
            return $this->db->get('product_details')->row()->price;
        }
        else {
            $this->db->select('price');
            $this->db->where('products_id',$product_id);
            $this->db->where('branch_id',$branch_id);
            $this->db->group_start();
            $this->db->where('type',1);
            $this->db->or_where('type',2);
            $this->db->group_end();
            $this->db->where('status',1);
            $this->db->order_by('product_details_id', 'DESC');
            $this->db->limit(1);
            return $this->db->get('product_details')->row()->price;
        }*/
        /* if ($branch_id == '') {
            $this->db->select('price');
            $this->db->where('products_id',$product_id);
            $this->db->where('status',1);
            $this->db->order_by('products_id', 'DESC');
            $this->db->limit(1);
            return $this->db->get('products')->row()->price;
        }
        else {
            $this->db->select('price');
            $this->db->where('products_id',$product_id);
            $this->db->where('branch_id',$branch_id);
            $this->db->where('status',1);
            $this->db->order_by('products_id', 'DESC');
            $this->db->limit(1);
            return $this->db->get('products')->row()->price;
        } */
        $this->db->select('price');
        $this->db->where('products_id',$product_id);
        $this->db->where('status',1);
        $this->db->order_by('products_id', 'DESC');
        $this->db->limit(1);
        return $this->db->get('products')->row()->price;
    }
    
    function last_price_buy($product_id)
    {
            $this->db->select('price');
            $this->db->where('products_id',$product_id);
            return $this->db->get('products')->row()->price;
    }
    function last_price_buy_farma($product_id)
    {
            $this->db->select('farma');
            $this->db->where('products_id',$product_id);
            return $this->db->get('products')->row()->farma;
    }
    function last_price_buy_my($product_id)
    {
            $this->db->select('precio_mayorista');
            $this->db->where('products_id',$product_id);
            return $this->db->get('products')->row()->precio_mayorista;
    }
    function last_price_buy_ferretero($product_id)
    {
            $this->db->select('precio_ferretero');
            $this->db->where('products_id',$product_id);
            $row = $this->db->get('products')->row();
            return isset($row->precio_ferretero) ? $row->precio_ferretero : 0;
    }
    
    function last_cost($product_id, $branch_id = '')
    {
        /*if ($branch_id == '') {
            $this->db->select('cost');
            $this->db->where('products_id',$product_id);
            $this->db->group_start();
            $this->db->where('type',1);
            $this->db->or_where('type',2);
            $this->db->group_end();
            $this->db->where('status',1);
            $this->db->order_by('product_details_id', 'DESC');
            $this->db->limit(1);
            return $this->db->get('product_details')->row()->cost;
        }
        else {
            $this->db->select('cost');
            $this->db->where('products_id',$product_id);
            $this->db->where('branch_id',$branch_id);
            $this->db->group_start();
            $this->db->where('type',1);
            $this->db->or_where('type',2);
            $this->db->group_end();
            $this->db->where('status',1);
            $this->db->order_by('product_details_id', 'DESC');
            $this->db->limit(1);
            return $this->db->get('product_details')->row()->cost;
        }*/
        /* if ($branch_id == '') {
            $this->db->select('cost');
            $this->db->where('products_id',$product_id);
            $this->db->where('status',1);
            $this->db->order_by('products_id', 'DESC');
            $this->db->limit(1);
            return $this->db->get('products')->row()->cost;
        }
        else {
            $this->db->select('cost');
            $this->db->where('products_id',$product_id);
            $this->db->where('branch_id',$branch_id);
            $this->db->where('status',1);
            $this->db->order_by('products_id', 'DESC');
            $this->db->limit(1);
            return $this->db->get('products')->row()->cost;
        } */
        $this->db->select('cost');
        $this->db->where('products_id',$product_id);
        $this->db->where('status',1);
        $this->db->order_by('products_id', 'DESC');
        $this->db->limit(1);
        return $this->db->get('products')->row()->cost;
    }
    
    function primerDiaSemana($year, $month, $day){
        // Número de la semana
        $semana=date("W",mktime(0,0,0,$month,$day,$year));
        // Día de la semana de la fecha dada
        $diaSemana=date("w",mktime(0,0,0,$month,$day,$year));
        // 0 es el domingo
        if($diaSemana==0){ $diaSemana=7; }
        // A la fecha recibida, le restamos el dia de la semana y obtendremos el lunes
        $primerDia= date("d/m",mktime(0,0,0,$month,$day-$diaSemana+1,$year));
        return $primerDia;
    }

    public function ultimoDiaSemana($year, $month, $day){
        // Número de la semana
        $semana=date("W",mktime(0,0,0,$month,$day,$year));
        // Día de la semana de la fecha dada 
        $diaSemana=date("w",mktime(0,0,0,$month,$day,$year));
        // 0 es domingo
        if($diaSemana==0){ $diaSemana=7; }
        // A la fecha recibida, le sumamos el dia de la semana menos siete y obtendremos el domingo
        $ultimoDia=date("d/m",mktime(0,0,0,$month,$day+(7-$diaSemana),$year));
        
        return $ultimoDia;
    }

    function last_price_my($product_id, $branch_id = '')
    {
        if ($branch_id == '') 
        {
            $this->db->select('price');
            $this->db->where('products_id',$product_id);
            $this->db->group_start();
            $this->db->where('type',1);
            $this->db->or_where('type',2);
            $this->db->group_end();
            $this->db->where('status',1);
            $this->db->order_by('product_details_id', 'DESC');
            $this->db->limit(1);
            $price = $this->db->get('product_details')->row()->price;
            
            $mayorista = $this->db->get_where('settings', array('type'=>'mayorista'))->row()->description/100 ;
            $total = $price-($price * $mayorista);
            return $total;
        }
        else 
        {
            $this->db->select('price');
            $this->db->where('products_id',$product_id);
            $this->db->where('branch_id',$branch_id);
            $this->db->group_start();
            $this->db->where('type',1);
            $this->db->or_where('type',2);
            $this->db->group_end();
            $this->db->where('status',1);
            $this->db->order_by('product_details_id', 'DESC');
            $this->db->limit(1);
            $price = $this->db->get('product_details')->row()->price;
            
            $mayorista = $this->db->get_where('settings', array('type'=>'mayorista'))->row()->description/100 ;
            $total = $price-($price * $mayorista);
            return $total;
        }
    }


    function get_product_provider_ids($product_id)
    {
        $ids = array();
        if ($this->db->table_exists('product_providers')) {
            $q = $this->db->get_where('product_providers', array('products_id' => $product_id));
            foreach ($q->result_array() as $r) {
                $ids[] = (int) $r['provider_id'];
            }
        }
        if (empty($ids)) {
            $p = $this->db->get_where('products', array('products_id' => $product_id))->row();
            if ($p && !empty($p->provider)) {
                $ids[] = (int) $p->provider;
            }
        }
        return array_values(array_unique(array_filter($ids)));
    }

    function sync_product_providers($product_id, $provider_ids)
    {
        if (!$this->db->table_exists('product_providers')) {
            return;
        }
        $provider_ids = array_values(array_unique(array_filter(array_map('intval', (array) $provider_ids))));
        $this->db->where('products_id', $product_id)->delete('product_providers');
        foreach ($provider_ids as $pid) {
            if ($pid > 0) {
                $this->db->insert('product_providers', array(
                    'products_id' => $product_id,
                    'provider_id' => $pid
                ));
            }
        }
    }

    function resolve_product_providers_from_post()
    {
        $providers = $this->input->post('providers');
        if (!is_array($providers) || empty($providers)) {
            $single = $this->input->post('provider');
            $providers = ($single !== null && $single !== '') ? array($single) : array();
        }

        $resolved = array();
        $created_new = false;
        foreach ($providers as $p) {
            if ($p === 'Nuevo' || $p === 'nuevo') {
                if ($created_new) {
                    continue;
                }
                $provider = array(
                    'name'     => $this->input->post('new_provider_name'),
                    'manager'  => $this->input->post('new_provider_encargado'),
                    'phone'    => $this->input->post('new_provider_phone'),
                    'whatsapp' => $this->input->post('new_provider_whatsapp'),
                    'email'    => $this->input->post('new_provider_email'),
                );
                $this->db->insert('provider', $provider);
                $new_id = (int) $this->db->insert_id();
                if ($new_id > 0) {
                    $resolved[] = $new_id;
                    $created_new = true;
                    $message = 'Ha creado un nuevo proveedor denominado '.$this->input->post('new_provider_name');
                    $this->insert_binnacle($message);
                    $this->insert_notification($message, base64_encode('admin/proveedores/'), 'proveedores', 'Usuarios');
                }
            } elseif (is_numeric($p) && (int) $p > 0) {
                $resolved[] = (int) $p;
            }
        }
        return array_values(array_unique($resolved));
    }

    function create_product()
    {
        $codigo = $this->input->post('code');
        
        if($_FILES['img']['size'] > 0)
        {
                
            $data['img'] = $codigo.'.jpg';

            move_uploaded_file($_FILES["img"]["tmp_name"], "uploads/productos/".$codigo.".jpg");
        }

        if ($this->input->post('branch') == 'Nuevo') 
        {
            $branch['name']    = $this->input->post('new_branch_name');
            $branch['manager'] = $this->session->userdata('login_user_id');
            $branch['tel']     = $this->input->post('new_branch_phone');    
            $branch['address'] = $this->input->post('new_branch_address');    
            $this->db->insert('branch', $branch);
            $branch_id = $this->db->insert_id();
            $data['branch_id'] = $branch_id; 

            $message = 'Ha ingresado una nueva sucursal denominada '.$this->input->post('new_branch_name');
            $this->insert_binnacle($message);

            $data['stock_inventory'] = $this->input->post('stock');
            $data['stock_bodega']    = 0;

        }
        
        elseif($this->input->post('branch') == 0)
        {
            $branch_id               = $this->input->post('branch');
            $data['branch_id']       = $branch_id; 
            $data['stock_inventory'] = 0;
            $data['stock_bodega']    = $this->input->post('stock');

        }
        
        elseif($this->input->post('branch') >= 1)
        {
            $branch_id               = $this->input->post('branch');
            $data['branch_id']       = $this->input->post('branch'); 
            $data['stock_inventory'] = $this->input->post('stock');
            $data['stock_bodega']    = 0;
        }

        if (is_numeric($this->input->post('mark'))) 
        {
            $data['mark'] = $this->input->post('mark');
        }
        
        else
        {
            $mark['name']      = $this->input->post('mark');
            $mark['branch_id'] = $this->session->userdata('branch_id');
            $mark['status']    = 1;
            $this->db->insert('mark', $mark);
            $data['mark'] = $this->db->insert_id();
        }

        $provider_ids = $this->resolve_product_providers_from_post();
        $data['provider'] = !empty($provider_ids) ? $provider_ids[0] : 0;

        if (is_numeric($this->input->post('category'))) 
        {
            $data['category'] = $this->input->post('category');
        }
        
        else
        {
            $category['name']      = $this->input->post('category');
            $category['branch_id'] = $this->session->userdata('branch_id');
            $category['status']    = 1;
            $this->db->insert('categories', $category);
            $data['category'] = $this->db->insert_id();
        }

        if (is_numeric($this->input->post('type_product_id'))) 
        {
            $data['type_product_id'] = $this->input->post('type_product_id');
        }
        
        else
        {
            $tipo_p['name']      = $this->input->post('type_product_id');
            $tipo_p['branch_id'] = $this->session->userdata('branch_id');
            $tipo_p['status']    = 1;
            $this->db->insert('type_product', $tipo_p);
            $data['type_product_id'] = $this->db->insert_id();
        }

        $this->ensure_product_code_alt_column();
        $data['name']               = $this->input->post('name');
        $data['code']               = $codigo;
        $data['code_alt']           = trim((string)$this->input->post('code_alt'));
        $data['alert']              = $this->input->post('alert');
        $data['presentation']       = $this->input->post('selected_caja');
        $data['weight']             = $this->input->post('weight');
        $data['farma']              = $this->input->post('farma');
        $data['precio_mayorista']   = $this->input->post('may');
        $data['precio_ferretero']   = $this->input->post('ferretero');
        $data['old_may']            = $this->input->post('old_may');
        $data['unit']               = $this->input->post('unit');
        $data['description']        = trim($this->input->post('description'));
        $data['price']              = $this->input->post('price');
        $data['old_price']          = $this->input->post('old_price');
        $data['cost']               = $this->input->post('cost');
        $data['costo_iva']          = $this->input->post('costo_iva');
        $data['gain']               = $this->input->post('totalGanancia');
        $data['corridor']           = $this->input->post('corridor');
        $data['pallet']             = $this->input->post('pallet');
        $data['shelf']              = $this->input->post('shelf');
        $data['level']              = $this->input->post('level');
        if($this->input->post('selected_caja')=='Caja'){
            $data['id_prod_matriz']     = $this->db->get_where('products',array('code'=>$this->input->post('prod_matriz'), 'status'=>1))->row()->products_id;
        $data['prod_matriz']        = $this->input->post('prod_matriz');
        $data['cnt_prod_matriz']    = $this->input->post('cnt_prod_matriz');
        }
        $data['class_product_id'] = $this->input->post('class_product_id');
        
        $data['iva']    = $this->input->post('iva_check');
        $this->db->insert('products', $data); 
        $product_id = $this->db->insert_id();
        $this->sync_product_providers($product_id, $provider_ids);
        
        $message    = 'Ha creado un producto llamado: '.$this->input->post('name');
        $this->insert_binnacle($message);

        $dat2['products_id'] = $product_id;
        $dat2['user_id']     = $this->session->userdata('login_user_id');
        $dat2['branch_id']   = $branch_id;
        $dat2['type']        = 1;
        $dat2['provider']    = $data['provider'];
        $dat2['amount']      = $this->input->post('stock');
        $dat2['price']       = $this->input->post('price');
        $dat2['cost']        = $this->input->post('cost');
        $dat2['description'] = $this->input->post('description');
        $dat2['expiration']  = date("Y-m-d", strtotime($this->input->post('expiration')));
        $dat2['date']        = date('Y-m-d');
        $dat2['iva']         = $this->input->post('iva_check');
        
        $this->db->insert('product_details', $dat2); 
        
                $dat_lote['code']       = 'Inicial';
                $dat_lote['id_producto']= $product_id;
                $dat_lote['fecha']      = date('Y-m-d');
                $dat_lote['fecha_vencimiento']= date("Y-m-d", strtotime($this->input->post('expiration')));
                $dat_lote['transaccion']= 'Compra';
                $dat_lote['cantidad']   = $this->input->post('stock');
                $dat_lote['existencia'] = $this->input->post('stock');
                $dat_lote['precio']     = $this->input->post('cost');
                $dat_lote['branch_id']  = $branch_id;
                $this->db->insert('lotes', $dat_lote); 
                
        $name    = $this->db->get_where('products',array('products_id'=>$product_id))->row()->name;
        $message = 'Ha agregado un nuevo lote de '.$name;
        $this->insert_binnacle($message);

        $this->insert_notification($message, base64_encode('admin/producto_detalle/'.$product_id), 'inventario', 'Inventario');
    }

    function update_product($ID)
    {
        log_message("error",'entro a editar');
        $codigo = $this->db->get_where('products', array('products_id'=>$ID))->row()->code;
        
        if($_FILES['img']['size'] > 0){
                
            $data['img'] = $codigo.'.jpg';

            move_uploaded_file($_FILES["img"]["tmp_name"], "uploads/productos/".$codigo.".jpg");
        }

        if (is_numeric($this->input->post('mark'))) {
            $data['mark'] = $this->input->post('mark');
        }
        else{
            $mark['name']      = $this->input->post('mark');
            $mark['branch_id'] = $this->session->userdata('branch_id');
            $mark['status']    = 1;
            $this->db->insert('mark', $mark);
            $data['mark'] = $this->db->insert_id();
        }

        if (is_numeric($this->input->post('category'))) {
            $data['category'] = $this->input->post('category');
        }
        else{
            $category['name']      = $this->input->post('category');
            $category['branch_id'] = $this->session->userdata('branch_id');
            $category['status']    = 1;
            $this->db->insert('categories', $category);
            $data['category'] = $this->db->insert_id();
        }

        if (is_numeric($this->input->post('type_product_id'))) {
            $data['type_product_id'] = $this->input->post('type_product_id');
        }
        else{
            $tipo_p['name']      = $this->input->post('type_product_id');
            $tipo_p['branch_id'] = $this->session->userdata('branch_id');
            $tipo_p['status']    = 1;
            $this->db->insert('type_product', $tipo_p);
            $data['type_product_id'] = $this->db->insert_id();
        }
        
        $this->ensure_product_code_alt_column();
        $data['class_product_id'] = $this->input->post('class_product_id');
        $data['type_product_id'] = $this->input->post('type_product_id');
        $data['name']               = $this->input->post('name');
        $data['code']               = $this->input->post('code');
        $data['code_alt']           = trim((string)$this->input->post('code_alt'));
        $data['precio_mayorista']   = $this->input->post('may');
        $data['precio_ferretero']   = $this->input->post('ferretero');
        $provider_ids               = $this->resolve_product_providers_from_post();
        $data['provider']           = !empty($provider_ids) ? $provider_ids[0] : 0;
        $data['price']              = $this->input->post('price');
        $data['farma']              = $this->input->post('farma');
        $data['cost']               = $this->input->post('cost');
        $data['costo_iva']          = $this->input->post('costo_iva');
        $data['alert']              = $this->input->post('alert');
        $data['presentation']       = $this->input->post('selected_caja');
        $data['weight']             = $this->input->post('weight');
        $data['unit']               = $this->input->post('unit');
        $data['corridor']           = $this->input->post('corridor');
        $data['pallet']             = $this->input->post('pallet');
        $data['shelf']              = $this->input->post('shelf');
        $data['level']              = $this->input->post('level');
        $data['description']        = trim($this->input->post('description'));
        if($this->input->post('selected_caja')=='Caja'){
        $data['prod_matriz']        = $this->input->post('prod_matriz');
        $data['id_prod_matriz']     = $this->db->get_where('products',array('code'=>$this->input->post('prod_matriz')))->row()->products_id; 
        $data['cnt_prod_matriz']    = $this->input->post('cnt_prod_matriz');   
        }
        $data['iva']                = $this->input->post('iva_check');
        //log_message("error",'IVA'.$data['iva']);
        $this->db->where('products_id', $ID);
        $this->db->update('products',  $data);
        $this->sync_product_providers($ID, $provider_ids);
        $message = 'Ha actualizado el producto: '.$this->input->post('name');
        $this->insert_binnacle($message);        
    }

    function ensure_product_code_alt_column()
    {
        static $checked = false;
        if ($checked) return;
        $checked = true;
        if ($this->db->table_exists('products') && !$this->db->field_exists('code_alt', 'products')) {
            $this->db->query("ALTER TABLE `products` ADD COLUMN `code_alt` VARCHAR(60) NULL DEFAULT NULL AFTER `code`");
            $this->db->query("ALTER TABLE `products` ADD INDEX `idx_products_code_alt` (`code_alt`)");
        }
    }

    function ensure_sales_credit_days_columns()
    {
        static $checked = false;
        if ($checked) return;
        $checked = true;
        if (!$this->db->table_exists('sales')) return;
        if (!$this->db->field_exists('dias_credito', 'sales')) {
            $this->db->query("ALTER TABLE `sales` ADD COLUMN `dias_credito` INT(11) NOT NULL DEFAULT 0 AFTER `credito`");
        }
        if (!$this->db->field_exists('date_due', 'sales')) {
            $this->db->query("ALTER TABLE `sales` ADD COLUMN `date_due` DATE NULL DEFAULT NULL AFTER `dias_credito`");
            $this->db->query("ALTER TABLE `sales` ADD INDEX `idx_sales_date_due` (`date_due`)");
        }
    }

    function ensure_shopping_credit_days_columns()
    {
        static $checked = false;
        if ($checked) return;
        $checked = true;
        if (!$this->db->table_exists('shopping')) return;
        if (!$this->db->field_exists('dias_credito', 'shopping')) {
            $this->db->query("ALTER TABLE `shopping` ADD COLUMN `dias_credito` INT(11) NOT NULL DEFAULT 0 AFTER `credito`");
        }
        if (!$this->db->field_exists('date_due', 'shopping')) {
            $this->db->query("ALTER TABLE `shopping` ADD COLUMN `date_due` DATE NULL DEFAULT NULL AFTER `dias_credito`");
            $idx = $this->db->query("SHOW INDEX FROM `shopping` WHERE Key_name = 'idx_shopping_date_due'");
            if (!$idx || $idx->num_rows() == 0) {
                $this->db->query("ALTER TABLE `shopping` ADD INDEX `idx_shopping_date_due` (`date_due`)");
            }
        }
    }

    /** Normaliza plazo de crédito (ventas/compras): 30, 60, 90 o 91. */
    function normalize_sale_dias_credito($dias)
    {
        $dias = (int)$dias;
        if (in_array($dias, array(30, 60, 90, 91), true)) {
            return $dias;
        }
        return 0;
    }

    /** Agrupa plazos legacy (15/45) al bucket de control. */
    function bucket_credit_dias($dias)
    {
        $dias = (int)$dias;
        if (in_array($dias, array(30, 60, 90, 91), true)) return $dias;
        if ($dias <= 0) return 0;
        if ($dias <= 30) return 30;
        if ($dias <= 60) return 60;
        if ($dias <= 90) return 90;
        return 91;
    }

    function get_sale_credit_plazo_label($dias)
    {
        $dias = $this->bucket_credit_dias($dias);
        if ($dias === 30) return '1-30 días';
        if ($dias === 60) return '31-60 días';
        if ($dias === 90) return '61-90 días';
        if ($dias === 91) return 'Más de 91 días';
        return 'Sin plazo';
    }

    function calculate_sale_date_due($sale_date, $dias_credito)
    {
        $dias = $this->normalize_sale_dias_credito($dias_credito);
        if ($dias <= 0) {
            // legacy 15/45 u otros: usar el número real para vencimiento
            $dias = (int)$dias_credito;
        }
        if ($dias <= 0 || empty($sale_date) || $sale_date === '0000-00-00') {
            return null;
        }
        return date('Y-m-d', strtotime($sale_date.' +'.$dias.' days'));
    }

    function build_sale_credit_terms($is_credit, $sale_date = null, $dias_override = null)
    {
        $this->ensure_sales_credit_days_columns();
        if (!$is_credit) {
            return array('dias_credito' => 0, 'date_due' => null);
        }
        $raw_dias = ($dias_override !== null && $dias_override !== '')
            ? $dias_override
            : $this->input->post('dias_credito');
        // Si el form manda el campo dos veces, PHP puede devolver array: usar el último valor válido
        if (is_array($raw_dias)) {
            $raw_dias = end($raw_dias);
        }
        $dias = $this->normalize_sale_dias_credito($raw_dias);
        if ($dias <= 0) {
            $dias = 30; // fallback seguro si llegó sin plazo
        }
        if (empty($sale_date)) {
            $sale_date = date('Y-m-d');
        }
        return array(
            'dias_credito' => $dias,
            'date_due' => $this->calculate_sale_date_due($sale_date, $dias)
        );
    }

    function build_shopping_credit_terms($is_credit, $shop_date = null, $dias_override = null)
    {
        $this->ensure_shopping_credit_days_columns();
        return $this->build_sale_credit_terms($is_credit, $shop_date, $dias_override);
    }

    function delete_product($ID){
        $data['status'] = 0;
        $this->db->where('products_id', $ID);
        $this->db->update('products', $data);

        $message = 'Ha eliminado el producto:'.$this->get_products()->row()->name;
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/inventario/'), 'inventario', 'Inventario');
    }

    function create_lote(){
        $products_id = $this->input->post('products_id');

        $data['products_id'] = $this->input->post('products_id');
        $data['user_id']     = $this->session->userdata('login_user_id');
        $data['branch_id']   = $this->session->userdata('branch_id');
        $data['type']        = 1;
        $data['provider']    = $this->input->post('provider_id');
        $data['amount']      = $this->input->post('amount');
        $data['cost']        = $this->input->post('cost');
        $data['price']       = $this->input->post('price');
        $data['description'] = $this->input->post('description');
        $dat2['iva']         = $this->db->get_where('products', array('products_id'=>$this->input->post('products_id')));
        
        $this->db->insert('product_details', $data); 
        $name = $this->db->get_where('products',array('products_id'=>$this->input->post('products_id')))->row()->name;
        $message = 'Ha agregado un nuevo lote de '.$name;
        $this->insert_binnacle($message);

    }

    function edit_lote(){
        
        $data['user_id']     = $this->session->userdata('login_user_id');
        $data['branch_id']   = $this->session->userdata('branch_id');
        $data['provider']    = $this->input->post('provider_id');
        $data['amount']      = $this->input->post('amount');
        $data['cost']        = $this->input->post('cost');
        $data['price']       = $this->input->post('price');
        $data['description'] = $this->input->post('description');
        
        $this->db->where('product_details_id',$this->input->post('product_details_id'));
        $this->db->update('product_details', $data); 

        $name = $this->db->get_where('products',array('products_id'=>$this->input->post('products_id')))->row()->name;
        $message = 'Ha actualizado un lote de '.$name;
        $this->insert_binnacle($message);

    }

    function delete_lote($product_details_id){
        

        $data['status'] =0;
        
        $this->db->where('product_details_id',$product_details_id);
        $this->db->update('product_details', $data); 

        $message = 'Ha eliminado un nuevo lote de '.$name;
        $this->insert_binnacle($message);

    }

    /*function devolucion_producto($product_id) Old
    {
        $branch_id   = $this->session->userdata('branch_id');
        $datetime    = date('Y-m-d H:i:s');

        $detalle_id  = $this->input->post('product_details_id');
        $amount_orig = $this->input->post('amount_orig');
        $cost_orig   = $this->input->post('cost_orig');
        $amount_dev  = $this->input->post('amount_dev');
        $cost_dev    = $this->input->post('cost_dev');
        $sub_dev     = $this->input->post('sub_dev');
        $dif         = $this->input->post('dif');
        $concepto    = $this->input->post('concepto_dif');

        $producto = $this->db->get_where('products', array('products_id'=>$product_id))->row_array();
        $num_lotes = sizeof($detalle_id);
        $lotes = array();
        $count = 0;
        for ($i=0; $i < $num_lotes ; $i++) { 
            $new_products = array('product' => $product_id, 'detail_id' => $detalle_id[$i], 'amount' => $amount_dev[$i], 'price' => $cost_dev[$i], 'sub'=>$sub_dev[$i], 'dif'=>$dif[$i], 'concepto'=>$concepto[$i]);
            array_push($lotes, $new_products);
            if ($amount_dev[$i] != "" || $amount_dev[$i] != null || $amount_dev[$i] > 0) {

                $data['date']         = date('Y-m-d');
                $data['products_id']  = $product_id;
                $data['branch_id']    = $branch_id;
                $data['user_id']      = $this->session->userdata('login_user_id');
                $data['type']         = 3;
                $data['provider']     = $producto['provider'];
                $data['amount']       = $amount_dev[$i];
                $data['cost']         = $cost_orig[$i];
                $data['price']        = $cost_dev[$i];
                $data['activity_ref'] = $detalle_id[$i];
                $data['description']  = 'Devolución';
                $this->db->insert('product_details', $data); 
                $message = 'Ha devuelto el producto '.$producto['name'].' con id de lote: '.$detalle_id[$i];
                $this->insert_binnacle($message);
                $this->insert_notification($message, base64_encode('admin/inventario/'), 'inventario', 'Inventario_devolucion');
                $count++;
            }
        }

        $dat2['code']      = $this->input->post('code');
        $dat2['branch_id'] = $branch_id;
        $dat2['datetime']  = $datetime;
        $dat2['date']      = date("Y-m-d", strtotime($this->input->post('date')));
        $dat2['week']      = date('W');
        $dat2['month']     = date('m');
        $dat2['year']      = date('Y');
        $dat2['num_lotes'] = $count;
        $dat2['lotes']     = json_encode($lotes);
        $dat2['origin']    = $this->input->post('origin');
        $dat2['total']     = $this->input->post('ttl');
        $dat2['loss']      = $this->input->post('perdida');
        $dat2['type']      = 1;
        $dat2['concept']   = 'Devolución';
        $this->db->insert('losse_returns', $dat2);
    }*/
    
    function devolucion_producto($product_id)
    {
        $branch_id   = $this->session->userdata('branch_id');
        $datetime    = date('Y-m-d H:i:s');
        $code_dev    = $this->input->post('code');
        $detalle_id  = $this->input->post('product_details_id');
        $amount_orig = $this->input->post('amount_orig');
        $cost_orig   = $this->input->post('cost_orig');
        $amount_dev  = $this->input->post('amount_dev');
        $cost_dev    = $this->input->post('cost_dev');
        $sub_dev     = $this->input->post('sub_dev');
        $dif         = $this->input->post('dif');
        $concepto    = $this->input->post('concepto_dif');

        $producto = $this->db->get_where('products', array('products_id'=>$product_id))->row_array();
        $num_lotes = is_array($detalle_id) ? sizeof($detalle_id) : 0;
        $lotes = array();
        $count = 0;
        for ($i=0; $i < $num_lotes ; $i++) {
            $qty = isset($amount_dev[$i]) ? floatval($amount_dev[$i]) : 0;
            $new_products = array(
                'product' => $product_id,
                'detail_id' => $detalle_id[$i],
                'amount' => $qty,
                'price' => $cost_dev[$i],
                'sub' => $sub_dev[$i],
                'dif' => $dif[$i],
                'concepto' => $concepto[$i]
            );
            array_push($lotes, $new_products);
            if ($qty > 0) {
                $data['date']         = date('Y-m-d');
                $data['code']         = $code_dev;
                $data['products_id']  = $product_id;
                $data['branch_id']    = $branch_id;
                $data['user_id']      = $this->session->userdata('login_user_id');
                $data['type']         = 3;
                $data['provider']     = $producto['provider'];
                $data['amount']       = $qty;
                $data['cost']         = $cost_orig[$i];
                $data['price']        = $cost_dev[$i];
                $data['activity_ref'] = $detalle_id[$i];
                $data['description']  = 'Devolución';
                $data['status']       = 1;
                $this->db->insert('product_details', $data);
                $this->alerta_stock($product_id);
                $message = 'Ha devuelto el producto '.$producto['name'].' con id de lote: '.$detalle_id[$i];
                $this->insert_binnacle($message);
                $this->insert_notification($message, base64_encode('admin/inventario/'), 'inventario', 'Inventario_devolucion');
                $count++;
            }
        }

        if ($count > 0) {
            $dat2['code']        = $code_dev;
            $dat2['branch_id']   = $branch_id;
            $dat2['datetime']    = $datetime;
            $dat2['date']        = $this->input->post('date') ? date("Y-m-d", strtotime($this->input->post('date'))) : date('Y-m-d');
            $dat2['week']        = date('W');
            $dat2['month']       = date('m');
            $dat2['year']        = date('Y');
            $dat2['num_lotes']   = $count;
            $dat2['lotes']       = json_encode($lotes);
            $dat2['origin']      = $this->input->post('origin');
            $dat2['total']       = $this->input->post('ttl');
            $dat2['loss']        = $this->input->post('perdida');
            $dat2['type']        = 1;
            $dat2['concept']     = 'Devolución';
            $dat2['status']      = 1;
            $dat2['responsable'] = $this->session->userdata('login_user_id');
            $this->db->insert('losse_returns', $dat2);
        }
    }

    function record_devolucion() {
        $branch_id   = $this->input->post('branch');
        $datetime    = date('Y-m-d H:i:s');
        $code_dev    = $this->input->post('code');

        $product_id = $this->input->post('product');
        $cost       = $this->input->post('cost');
        $amount     = $this->input->post('amount');
        $sub        = $this->input->post('sub');

        if (!is_array($product_id) || sizeof($product_id) == 0) {
            return;
        }

        $num_lotes = sizeof($product_id);
        $producto = array();

        for ($i=0; $i < $num_lotes ; $i++) {
            $producto_indi =  $this->db->get_where('products',array('products_id '=>$product_id[$i]))->row();
            if (!$producto_indi) continue;
            $iva = 0;
            if (!$producto_indi->iva) $iva = 0;
            else $iva = 1;
            $new_producto = array('product'=>$product_id[$i], 'amount'=>$amount[$i], 'price'=>$cost[$i], 'perdida'=>$sub[$i], 'iva'=>$iva);
            array_push($producto, $new_producto);

            $products_id_2 = 0; $cost2 = $cost[$i];
            if($producto_indi->presentation == 'Caja') {
                $products_id_2 = $product_id[$i];
                $id_produ = $producto_indi->id_prod_matriz;
                $amount2  = $amount[$i]*$producto_indi->cnt_prod_matriz;
                if($producto_indi->cnt_prod_matriz > 0) $cost2 = $cost[$i] / $producto_indi->cnt_prod_matriz;
            } else {
                $id_produ = $product_id[$i];
                $amount2  = $amount[$i];
            }

            $dat2['date']          = date('Y-m-d');
            $dat2['code']          = $code_dev;
            $dat2['products_id']   = $id_produ;
            $dat2['user_id']       = $this->session->userdata('login_user_id');
            $dat2['type']          = 3;
            $dat2['branch_id']     = $branch_id;
            $dat2['amount']        = $amount2;
            $dat2['provider']      = $producto_indi->provider;
            $dat2['cost']          = $cost2;
            $dat2['price']         = $cost2;
            $dat2['description']   = "Devolución";
            $dat2['activity_ref']  = $code_dev;
            $dat2['products_id_2'] = $products_id_2;
            $dat2['iva']           = $iva;
            $dat2['status']        = 1;
            $this->db->insert('product_details', $dat2);

            $this->alerta_stock($id_produ);

            $name = $producto_indi->name;
            $message = 'Registro como devolución '.$name.', ID: '.$product_id[$i].', Código: '.$code_dev;
            $this->insert_binnacle($message);
            $this->insert_notification($message, base64_encode('admin/inventario/'), 'inventario', 'Inventario_devolucion');
        }

        $data['code']        = $code_dev;
        $data['concept']     = 'Devolución';
        $data['origin']      = trim($this->input->post('concept'));
        $data['branch_id']   = $branch_id;
        $data['datetime']    = $datetime;
        $data['date']        = $this->input->post('date') ? date("Y-m-d", strtotime($this->input->post('date'))) : date('Y-m-d');
        $data['week']        = date('W');
        $data['month']       = date('m');
        $data['year']        = date('Y');
        $data['num_lotes']   = $num_lotes;
        $data['lotes']       = json_encode($producto);
        $data['loss']        = $this->input->post('ttl');
        $data['total']       = $this->input->post('ttl');
        $data['type']        = 1;
        $data['status']      = 1;
        $data['responsable'] = $this->session->userdata('login_user_id');
        $this->db->insert('losse_returns', $data);
    }
    function perdida_producto($product_id)
    {
        $branch_id   = $this->input->post('branch');
        $datetime    = date('Y-m-d H:i:s');

        $detalle_id  = $this->input->post('product_details_id');
        $amount_orig = $this->input->post('amount_orig');
        $cost_orig   = $this->input->post('cost_orig');
        $amount_per  = $this->input->post('amount_per');
        $cost_orig    = $this->input->post('cost_orig');
        $sub_per     = $this->input->post('sub_per');
        $per         = $this->input->post('per');

        $producto = $this->db->get_where('products', array('products_id'=>$product_id))->row_array();
        $num_lotes = sizeof($detalle_id);
        $lotes = array();
        $count = 0;
        for ($i=0; $i < $num_lotes ; $i++) { 
            $new_products = array('product' => $product_id, 'detail_id' => $detalle_id[$i], 'amount' => $amount_per[$i], 'price' => $cost_orig[$i], 'perdida'=>$sub_per[$i]);
            array_push($lotes, $new_products);
            if ($amount_per[$i] != "" || $amount_per[$i] != null || $amount_per[$i] > 0) {

                $data['date']         = date('Y-m-d');
                $data['products_id']  = $product_id;
                $data['branch_id']    = $branch_id;
                $data['user_id']      = $this->session->userdata('login_user_id');
                $data['type']         = 4;
                $data['provider']     = $producto['provider'];
                $data['amount']       = $amount_per[$i];
                $data['cost']         = $cost_orig[$i];
                $data['price']        = 0;
                $data['activity_ref'] = $detalle_id[$i];
                $data['description']  = 'Pérdida';
                $this->db->insert('product_details', $data); 
                $message = 'Ha registrado como pérdida el producto '.$producto['name'].' con id de lote: '.$detalle_id[$i];
                $this->insert_binnacle($message);
                $this->insert_notification($message, base64_encode('admin/inventario/'), 'inventario', 'Inventario_perdida');
                $count++;
            }
        }

        $dat2['code']      = $this->input->post('code');
        $dat2['branch_id'] = $branch_id;
        $dat2['datetime']  = $datetime;
        $dat2['date']      = date("Y-m-d", strtotime($this->input->post('date')));
        $dat2['week']      = date('W');
        $dat2['month']     = date('m');
        $dat2['year']      = date('Y');
        $dat2['num_lotes'] = $count;
        $dat2['lotes']     = json_encode($lotes);
        $dat2['loss']      = $this->input->post('ttl');
        $dat2['type']      = 1;
        $dat2['concept']   = 'Pérdida';
        $dat2['responsable'] = $this->session->userdata('login_user_id');
        $this->db->insert('losse_returns', $dat2);
    }
    
    function create_traslado(){

        $num = sizeof($this->input->post('products'));
        $products = $this->input->post('products');
        $envia = $this->input->post('branch_envia');
        $branch2 = $this->input->post('branch_recibe');
        $amount2 = $this->input->post('amount2');
        $lotes  = $this->input->post('lote');
        
        $code = $this->getCodeTraslado();
        $data_tras['code_traslado'] = $code;
        $data_tras['Desde']         = $envia;
        $data_tras['Hacia']         = $branch2;
        $data_tras['cantidad_prod'] = $num;
        $data_tras['responsable']   = $this->session->userdata('login_user_id');
        $data_tras['motivo']        = trim($this->input->post('motivo'));
        $data_tras['recibe']        = trim($this->input->post('recibe'));
        $data_tras['date']          = date("Y-m-d H:i:s");
        //echo 'Data traslado'."\n";
        //print_r($data_tras);
        $this->db->insert('traslado', $data_tras); 
        $id_traslado = $this->db->insert_id();
        
        $branch_name = $this->getBranch($envia); if ($envia == 0) $branch_name = "Bodega";
        $branch2_name = $this->getBranch($branch2); if ($branch2 == 0) $branch2_name = "Bodega";
        
        for($i=0; $i < count($products); $i++){
            $producto  = $this->db->get_where('products',array('products_id'=>$products[$i]))->row();
            $amount = $amounts[$i]; $cost = $producto->cost;
            $iva = 0;
            if (!$producto->iva) $iva = 0;
            else $iva = 1;
            $products_id_2 = 0;
            if($producto->presentation == 'Caja') {
                $id_produ      = $producto->id_prod_matriz;
                $amount        = $amount2[$i]*$producto->cnt_prod_matriz;
                $products_id_2 = $products[$i];
                if($producto->cnt_prod_matriz > 0) $cost = $producto->cost/$producto->cnt_prod_matriz;
                //echo "Lote.......";
                //print_r($lote_sel);
            } else {
                $id_produ = $products[$i];
                $amount   = $amount2[$i];
            }
            
            $lote_sel  = $this->db->get_where('lotes',array('id_producto'=>$id_produ,'branch_id'=>$envia,'existencia >'=>0))->row();
            $lotes_com = $this->db->order_by('lote_id','ASC')->get_where('lotes',array('id_producto'=>$id_produ,'branch_id'=>$envia,'existencia >'=>0))->result_array();
            
            $dat_lote['code']              = $code;
            $dat_lote['id_producto']       = $id_produ;
            $dat_lote['fecha']             = date('Y-m-d');
            $dat_lote['fecha_vencimiento'] = $lote_sel->fecha_vencimiento;
            $dat_lote['transaccion']       = 'Traslado';
            $dat_lote['cantidad']          = $amount;
            $dat_lote['existencia']        = $amount;
            $dat_lote['precio']            = $lote_sel->precio;
            $dat_lote['branch_id']         = $branch2;
            $this->db->insert('lotes', $dat_lote);
            
            //lote detail
            /* $detail_lote['lote_id'] = $lote_sel->lote_id;
            $detail_lote['code']    = $code;
            $detail_lote['cantidad']= $amount;
            $detail_lote['type']    = '2';
            $this->db->insert('lote_detail', $detail_lote);
            //print_r($detail_lote);
            
            //lotes
            $data_lote['lote_id']    = $lote_sel->lote_id;
            $data_lote['existencia'] = ($lote_sel->existencia - $amount);
            $this->db->where('lote_id',$lote_sel->lote_id);
            $this->db->update('lotes',$data_lote);
            //print_r($data_lote);*/
            
          /*  foreach ($lotes_com as $lote) {
                # code...
                $stock = $lote['existencia'];

                if($amount > 0) {
                    if($lote['existencia'] >= $amount) {*/
                        
                        $dat2['date']          = date('Y-m-d');
                        $dat2['code']          = $lote['code'];
                        $dat2['products_id']   = $id_produ;
                        $dat2['user_id']       = $this->session->userdata('login_user_id');
                        $dat2['type']          = 0;
                        $dat2['branch_id']     = $envia;
                        $dat2['amount']        = $amount;
                        $dat2['provider']      = $producto->provider; 
                        $dat2['price']         = $lote['precio'];
                        $dat2['cost']          = $cost;
                        $dat2['activity_ref']  = $code;
                        $dat2['description']   = 'Traslado a '.$branch2_name;
                        $dat2['id_traslado']   = $id_traslado;
                        $dat2['expiration']    = $lote['fecha_vencimiento'];
                        $dat2['products_id_2'] = $products_id_2;
                        $dat2['iva']           = $iva;
                    
                        $this->db->insert('product_details', $dat2);  
                        
                        $dat3['date']          = date('Y-m-d');
                        $dat3['code']          = $lote['code'];
                        $dat3['products_id']   = $id_produ;
                        $dat3['user_id']       = $this->session->userdata('login_user_id');
                        $dat3['type']          = 1;
                        $dat3['branch_id']     = $branch2;
                        $dat3['amount']        = $amount;
                        $dat3['provider']      = $producto->provider; 
                        $dat3['price']         = $lote['precio'];
                        $dat3['cost']          = $cost;
                        $dat3['activity_ref']  = $code;
                        $dat3['description']   = 'Traslado desde '.$branch_name;
                        $dat3['id_traslado']   = $id_traslado;
                        $dat3['expiration']    = $lote['fecha_vencimiento'];
                        $dat3['products_id_2'] = $products_id_2;
                        $dat3['iva']           = $iva;
                    
                        $this->db->insert('product_details', $dat3); 
    
                   /*     $new_existencia = $lote['existencia'] - $amount;
                        $this->db->where('lote_id', $lote['lote_id']);
                        $this->db->update('lotes',array('existencia'=>$new_existencia));
                        break;
                    } else {
                        $dat2['date']          = date('Y-m-d');
                        $dat2['code']          = $lote['code'];
                        $dat2['products_id']   = $id_produ;
                        $dat2['user_id']       = $this->session->userdata('login_user_id');
                        $dat2['type']          = 0;
                        $dat2['branch_id']     = $envia;
                        $dat2['amount']        = $lote['existencia'];
                        $dat2['provider']      = $producto->provider;
                        $dat2['price']         = $lote['precio'];
                        $dat2['cost']          = $cost;
                        $dat2['activity_ref']  = $code;
                        $dat2['description']   = 'Traslado a '.$branch2_name;
                        $dat2['id_traslado']   = $id_traslado;
                        $dat2['expiration']    = $lote['fecha_vencimiento'];
                        $dat2['products_id_2'] = $products_id_2;
                        $dat2['iva']           = $iva;
                    
                        $this->db->insert('product_details', $dat2);  
                        
                        $dat3['date']          = date('Y-m-d');
                        $dat3['code']          = $lote['code'];
                        $dat3['products_id']   = $id_produ;
                        $dat3['user_id']       = $this->session->userdata('login_user_id');
                        $dat3['type']          = 1;
                        $dat3['branch_id']     = $branch2;
                        $dat3['amount']        = $lote['existencia'];
                        $dat3['provider']      = $producto->provider;
                        $dat3['price']         = $lote['precio'];
                        $dat3['cost']          = $cost;
                        $dat3['activity_ref']  = $code;
                        $dat3['description']   = 'Traslado desde '.$branch_name;
                        $dat3['id_traslado']   = $id_traslado;
                        $dat3['expiration']    = $lote['fecha_vencimiento'];
                        $dat3['products_id_2'] = $products_id_2;
                        $dat3['iva']           = $iva;
                    
                        $amount = $amount - $lote['existencia'];
                        $this->db->insert('product_details', $dat3); 
    
                        $new_existencia = 0;
                        $this->db->where('lote_id', $lote['lote_id']);
                        $this->db->update('lotes',array('existencia'=>$new_existencia));
                    }
                }
            }*/
        }
    }


    function delete_traslado($traslado_id){
        
        $ref = $this->db->get_where('product_details', array('product_details_id'=>$traslado_id))->row()->activity_ref;
        $this->db->where('product_details_id', $ref);
        $this->db->where('description', 'Traslado');
        $this->db->delete('product_details');
        
        $this->db->where('activity_ref', $traslado_id);
        $this->db->where('description', 'Traslado');
        $this->db->delete('product_details');
        
        $this->db->where('product_details_id', $traslado_id);
        $this->db->delete('product_details');
        
    }
    
    function create_category()
    {
        $data['name']        = $this->input->post('name_category');
        $data['description'] = $this->input->post('description_category');
        $data['branch_id']   = $this->session->userdata('branch_id');
        $this->db->insert('categories', $data);  
        $message = 'Ha ingresado una nueva categoría denominada '.$this->input->post('name_category');
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/categorias/'), 'categorias', 'Categoria');
    }
    
    function update_category($id_category)
    {
        $data['name']        = $this->input->post('name_category');
        $data['description'] = $this->input->post('description_category');
        $this->db->where('category_id', $id_category);
        $this->db->update('categories', $data);
        
        $message = 'Ha actualizado la categoría denominada '.$this->input->post('name_category');
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/categorias/'), 'categorias', 'Categoria_update');
    }
    
    function delete_category($id_category)
    {
        $data['status']        = 0;
        $this->db->where('category_id', $id_category);
        $this->db->update('categories', $data);
        
        $message = 'Ha elimado la categoría con ID '.$id_category;
        $this->insert_binnacle($message);
    }

    function create_type_product()
    {
        $data['name']        = $this->input->post('name_type');
        $data['description'] = $this->input->post('description_type');
        $data['branch_id']   = $this->session->userdata('branch_id');
        $this->db->insert('type_product', $data);  
        $message = 'Ha ingresado un nuevo tipo de producto denominado '.$this->input->post('name_type');
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/type_product/'), 'tipo_producto', 'Tipo_producto');
    }
    
    function update_type_product($id_type_product)
    {
        $data['name']        = $this->input->post('name_type');
        $data['description'] = $this->input->post('description_type');
        $this->db->where('type_product_id', $id_type_product);
        $this->db->update('type_product', $data);
        
        $message = 'Ha actualizado el tipo de producto denominado '.$this->input->post('name_type');
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/type_product/'), 'tipo_producto', 'Tipo_producto_update');
    }
    
    function delete_type_product($id_type_product)
    {
        $data['status']        = 0;
        $this->db->where('type_product_id', $id_type_product);
        $this->db->update('type_product', $data);
        
        $message = 'Ha elimado el tipo de producto con ID '.$id_type_product;
        $this->insert_binnacle($message);
    }
    
    function create_class_product()
    {
        $data['name_class']        = $this->input->post('name_class');
        $data['description_class'] = $this->input->post('description_class');
        $this->db->insert('class_product', $data);  
        $message = 'Ha ingresado una nueva clase de producto denominado '.$this->input->post('name_class');
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/clase_p/'), 'clase_producto', 'Clase_producto');
    }
    
    function update_class_product($id_type_product)
    {
        $data['name_class']        = $this->input->post('name_class');
        $data['description_class'] = $this->input->post('description_class');
        $this->db->where('class_product_id', $id_type_product);
        $this->db->update('class_product', $data);
        
        $message = 'Ha actualizado la clase de producto denominado '.$this->input->post('name_class');
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/clase_p/'), 'clase_producto', 'Clase_producto');
    }
    
    function delete_class_product($id_class_product)
    {
        $data['status']        = 0;
        $this->db->where('class_product_id', $id_class_product);
        $this->db->update('class_product', $data);
        
        $message = 'Ha elimado la clase de producto con ID '.$id_class_product;
        $this->insert_binnacle($message);
    }

    function get_request(){
        $branch_id = $this->session->userdata('branch_id');
        return $this->db->get_where('shopping', array('status' => 1, 'branch_id'=>$branch_id));
    }

    function create_request($code)
    {
        $data['code']         = $code;
        $data['responsable']  = $this->input->post('responsable');
        $data['date_request'] = date("Y-m-d", strtotime($this->input->post('date_request')));
        $data['date']         = date("Y-m-d", strtotime($this->input->post('date')));
        $data['address']      = $this->input->post('address');
        $data['details']      = $this->input->post('details');
        $data['note']         = $this->input->post('note');
        $data['total']        = $this->input->post('ttl');
        $data['location']     = $this->input->post('location');
        $data['destiny']      = $this->input->post('destiny');

        $provider = $this->input->post('provider');
        if ($provider == "") {
            $provider = 0;
        }

        $data['provider']     = $provider;

        $product    = $this->input->post('name');
        $available  = $this->input->post('available');
        $request    = $this->input->post('amount_request');
        $give       = $this->input->post('amount_give');
        $price      = $this->input->post('price_buy');
        $sub        = $this->input->post('sub');

        $num_products = sizeof($product);

        $products_request = array();
        $products_update = array();
        for ($i=0; $i < $num_products ; $i++) {
            $new_products = array( 'product' => $product[$i], 'available'=>$available[$i], 'amount_request' => $request[$i], 'amount_give' => $give[$i], 'price_buy' => $price[$i], 'sub'=>$sub[$i]);
            array_push($products_request, $new_products);
            if ($available[$i] == '1') {
                $edit_products = array('product' => $product[$i], 'amount' => $give[$i], 'price_buy' => $price[$i], 'sub'=>$sub[$i]);
                array_push($products_update, $edit_products);
            }
        }

        $data['products']     = json_encode($products_request);
        $data['num_products'] = $num_products;
        $this->db->insert('request', $data); 
    
        $dat2['products']     = json_encode($products_update);
        $dat2['num_products'] = $num_products;
        $dat2['total']        = $this->input->post('ttl');
        $dat2['type']         = 2; 
        $this->db->where('code', $code);
        $this->db->update('shopping', $dat2);

        $message = 'Ha ingresado una nueva solicitud de compra con el código '.$code;
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/compras/'.$code), 'ver_compras', 'Solicitud');
    }

    function get_shopping(){
        $branch_id = $this->session->userdata('branch_id');
        return $this->db->order_by('shopping_id','DESC')->get_where('shopping', array('status' => 1, 'branch_id'=>$branch_id));
    }

    function get_shopping_table() {
        $branch_id = $this->session->userdata('branch_id');
        $initial = $this->input->post('initial');
        $final   = $this->input->post('final');
        //log_message("error", "Initial: $initial, Final: $final");
        if ($initial == '') $initial = date("Y-m-d");
        if ($final == '') $final = date("Y-m-d");
        //log_message("error", "Initial: $initial, Final: $final");
        $code = trim($this->input->post('code'));
        $type = $this->input->post('type');
        $admin_id = $this->input->post('admin_id');
        
        if ($code != '') $this->db->like('code', $code);
        if ($type != '') $this->db->where('type', $type);
        if ($admin_id != '') $this->db->where('provider', $admin_id);

        // Completadas (type=1): filtrar por date (compra). Solicitud/orden: date_request
        $this->db->where(
            "(CASE WHEN type = 1 THEN DATE(`date`) ELSE DATE(`date_request`) END) >= DATE(".$this->db->escape($initial).")",
            NULL,
            FALSE
        );
        $this->db->where(
            "(CASE WHEN type = 1 THEN DATE(`date`) ELSE DATE(`date_request`) END) <= DATE(".$this->db->escape($final).")",
            NULL,
            FALSE
        );
        $this->db->where('status', 1);
        $this->db->where('branch_id', $branch_id);
        $this->db->order_by('shopping_id', 'DESC');
        return $this->db->get('shopping');
    }
    
    function get_shopping_date($initial, $final) {
        $branch_id = $this->session->userdata('branch_id');
        $this->db->where(
            "(CASE WHEN type = 1 THEN DATE(`date`) ELSE DATE(`date_request`) END) >= DATE(".$this->db->escape($initial).")",
            NULL,
            FALSE
        );
        $this->db->where(
            "(CASE WHEN type = 1 THEN DATE(`date`) ELSE DATE(`date_request`) END) <= DATE(".$this->db->escape($final).")",
            NULL,
            FALSE
        );
        $this->db->where('status', 1);
        $this->db->where('branch_id', $branch_id);
        return $this->db->get('shopping');
    }
    
    function get_shopping_credit(){
        $branch_id = $this->session->userdata('branch_id');
        return $this->db->order_by('shopping_id','DESC')->get_where('shopping', array('status' => 1,'credito' => 1, 'branch_id'=>$branch_id));
    }

    function create_shopping()
    {
        $branch_id = $this->session->userdata('branch_id');
        $destino = $this->input->post('location');
        $datetime = date('Y-m-d H:i:s');
        $credito = $this->input->post('credito');
        $code = $this->input->post('code');
        $data['type']        = $this->input->post('type');
        $data['code']        = $this->input->post('code');
        $data['factura']     = $this->input->post('factura');
        $data['chk_factura'] = $this->input->post('chk_factura');
        $data['responsable'] = $this->input->post('responsable');
        $data['date']        = date("Y-m-d", strtotime($this->input->post('date')));
        $data['location']    = $this->input->post('location');
        $data['destiny']     = $destino;
        $data['details']     = $this->input->post('details');
        $data['total']       = $this->input->post('ttl');

        $provider_id        = $this->input->post('provider');
        if ($provider_id == "" || $provider_id == null) {
            $provider_id    = 0;
        }
        $data['branch_id']   = $branch_id;
        $data['datetime']    = $datetime;
        $proveedores         = '';
        $anterior = 0;

        $product    = $this->input->post('product');
        $expiration = $this->input->post('expiration');
        $amount     = $this->input->post('amount');
        $price_buy  = $this->input->post('price_buy');
        $discount   = $this->input->post('discount');
        $sub        = $this->input->post('sub');

        $num_products = sizeof($product);

        $products = array();
        for ($i=0; $i < $num_products ; $i++) { 
            $producto = $this->db->get_where('products',array('products_id'=>$product[$i]))->row();
            $new_products = array('product' => $product[$i], 'expiration' => $expiration[$i],'amount' => $amount[$i], 'price_buy' => $price_buy[$i], 'discount' => $discount[$i], 'sub'=>$sub[$i] );
            array_push($products, $new_products);
            if (($price_buy[$i] != "" || $price_buy[$i] != null) && ($sub[$i] != "" || $sub[$i] != null)) {
                $iva = 0;
                if (!$producto->iva) $iva = 0;
                else $iva = 1;

                $unit_price = floatval($price_buy[$i]);
                $disc = (is_array($discount) && isset($discount[$i]) && $discount[$i] !== '' && is_numeric($discount[$i]))
                    ? floatval($discount[$i]) : 0;
                if ($disc > 0) {
                    $unit_price = $unit_price * (1 - ($disc / 100));
                }

                if($producto->presentation == 'Caja'){
                    $id_producto = $producto->id_prod_matriz;
                    $cantidad = ($producto->cnt_prod_matriz*$amount[$i]);
                    if ($producto->cnt_prod_matriz > 0) $cost = $unit_price / $producto->cnt_prod_matriz;
                    else $cost = $unit_price;
                }else{
                    $id_producto = $product[$i];
                    $cantidad = $amount[$i];
                    $cost = $unit_price;
                }

                $dat2['date']         = date('Y-m-d');
                $dat2['products_id']  = $id_producto;
                $dat2['expiration']   = $expiration[$i];
                $dat2['branch_id']    = $destino;
                $dat2['user_id']      = $this->session->userdata('login_user_id');
                $dat2['type']         = 2;
                $dat2['provider']     = $this->db->get_where('products', array('products_id'=>$product[$i]))->row()->provider;
                $dat2['amount']       = $cantidad;
                $dat2['cost']         = $cost;
                $dat2['price']        = $this->last_price_buy($id_producto);
                $dat2['activity_ref'] = $this->input->post('code');
                $dat2['description']  = 'Compra';
                $dat2['iva']          = $iva;
                $dat2['status']       = 1;
                $this->db->insert('product_details', $dat2); 
                
                $dat_lote['code']       = $code;
                $dat_lote['id_producto']= $id_producto;
                $dat_lote['fecha']      = date('Y-m-d');;
                $dat_lote['fecha_vencimiento']= $expiration[$i];
                $dat_lote['transaccion']= 'Compra';
                $dat_lote['cantidad']   = $cantidad;
                $dat_lote['existencia'] = $cantidad;
                $dat_lote['precio']     = $cost;
                $dat_lote['branch_id']  = $destino;
                $dat_lote['chk_factura'] = $this->input->post('chk_factura');
                $this->db->insert('lotes', $dat_lote);

                // Promedio ponderado con lotes (incluye esta compra) y actualiza products.cost
                $this->recalculate_product_average_cost_from_lotes(
                    $id_producto,
                    $product[$i],
                    ($producto->presentation == 'Caja'),
                    $producto->cnt_prod_matriz,
                    $cost
                );
                
                $name    = $this->db->get_where('products',array('products_id'=>$dat2['products_id']))->row()->name;
                $message = 'Ha agregado un nuevo lote de '.$name;
                $this->insert_binnacle($message);
                $this->insert_notification($message, base64_encode('admin/inventario/'), 'inventario', 'Inventario');

                if ($anterior != $dat2['provider']) {
                    $proveedores .= $this->db->get_where('provider', array('provider_id'=>$dat2['provider']))->row()->name;
                
                    if (($i+1) != $num_products) {
                        $proveedores .= ', ';
                    }
                }
                $anterior = $dat2['provider'];
            }
        }

       /* if($num_products == 1){
            $provider_id = $this->db->get_where('products', array('products_id'=>$product[0]))->row()->provider;
        }*/
        
        $data['provider']    = $provider_id;
        $shop_date = !empty($data['date']) ? $data['date'] : date('Y-m-d');
        if($credito == 1){
            $data['credito'] = 1;
            $credit_terms = $this->build_shopping_credit_terms(true, $shop_date);
            $data['dias_credito'] = $credit_terms['dias_credito'];
            $data['date_due'] = $credit_terms['date_due'];
        }else{ 
            $data['credito'] = 0;
            $credit_terms = $this->build_shopping_credit_terms(false);
            $data['dias_credito'] = $credit_terms['dias_credito'];
            $data['date_due'] = $credit_terms['date_due'];
        }

        $data['products']     = json_encode($products);
        $data['num_products'] = $num_products;
        
        $data['promocion']    = $this->input->post('promocion');
        $md5 = str_replace(' ', '', date('Y m d H i s'));
        if($_FILES["factura_img"]["name"] != ''){
                $data["factura_img"] = $md5.str_replace(' ', '', $_FILES["factura_img"]["name"]);
                if ($_FILES["factura_img"]["type"]=='application/pdf') {
                    $data["factura_file"] = 'pdf';
                }
                else{
                    $data["factura_file"] = 'image';
                }
            }
        $this->db->insert('shopping', $data);  
        $message = 'Ha ingresado una nueva compra con el código '.$this->input->post('code');
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/detalles_compra/'.$this->input->post('code')), 'ver_compras', 'Compra');

        
        
        
        if($this->input->post('credito') != 1){
            $dat3['amount'] = $this->input->post('ttl');
    
            $dat3['origin'] = $this->input->post('origin');
            if ($dat3['origin'] == 0) {
                $cuenta = $this->db->get_where('account_bank', array('bank_id' => $dat3['origin'],'branch_id' => $branch_id,'status' => 1))->row_array();
            }
            else {
                $cuenta = $this->db->get_where('account_bank', array('account_bank_id' => $dat3['origin']))->row_array();
            }
            $saldo = $cuenta['current_balance'] - $dat3['amount'];
            $dat3['saldo_inicial'] = $cuenta['current_balance'];
            $dat3['nuevo_saldo']   = $saldo;
    
            $dat4['current_balance'] = $saldo;
    
            $this->db->where('account_bank_id', $cuenta['account_bank_id']);
            $this->db->update('account_bank', $dat4);
            
            if($_FILES["factura_img"]["name"] != ''){
                    $dat3["factura_img"] = $md5.str_replace(' ', '', $_FILES["factura_img"]["name"]);
                    if ($_FILES["factura_img"]["type"]=='application/pdf') {
                        $dat3["factura_type"] = 'pdf';
                    }
                    else{
                        $dat3["factura_type"] = 'image';
                    }
                }
            
            if ($this->input->post('ttl') == 0 || $this->input->post('ttl') == "" || $this->input->post('ttl') == null){
                $dat3['status']       = 2;
            }
            else{
                $dat3['status']       = 1;
            }
            
            $dat3['provider']        = $proveedores;
            $dat3['date']            = date("Y-m-d", strtotime($this->input->post('date')));
            $dat3['responsable']     = $this->input->post('responsable');
            $dat3['details']         = trim($this->input->post('details').' '.$this->input->post('note'));
            $dat3['datetime']        = $datetime;
            $dat3['admin_id']        = $this->session->userdata('login_user_id');
            $dat3['branch_id']       = $branch_id;
            $dat3['week']            = date('W');
            $dat3['month']           = date('m');
            $dat3['year']            = date('Y');
            $dat3['reference_id']    = $this->input->post('code');
            $dat3['table_reference'] = "shopping";
            $this->db->insert('expense', $dat3);
            $expense_id = $this->db->insert_id();
            move_uploaded_file($_FILES["factura_img"]["tmp_name"], 'uploads/vouchers/' . $md5.str_replace(" ", "", $_FILES["factura_img"]["name"]));
    
            if ($dat3['status'] == 1) {
                $message    = 'Ha ingresado un nuevo gasto con id: '.$expense_id.' con concepto: '.$dat3['details'].' y con un total de: '.$dat3['amount'];
                $this->insert_binnacle($message);
                $this->insert_notification($message, base64_encode('admin/egresos/'), 'ver_egresos', 'Egreso');
            }

            if ((string)$dat3['origin'] === '0' && floatval($dat3['amount']) > 0) {
                $this->registrar_movimiento_caja(
                    'egreso',
                    'compra',
                    floatval($dat3['amount']),
                    $this->input->post('code'),
                    'Compra pagada en efectivo '.$this->input->post('code'),
                    'Efectivo'
                );
            }
    
            $this->send_email_shopping($provider_id, $this->input->post('code'));
        }
        else{
            move_uploaded_file($_FILES["factura_img"]["tmp_name"], 'uploads/vouchers/' . $md5.str_replace(" ", "", $_FILES["factura_img"]["name"]));
            
        }
    }

    function add_stock()
    {
        $branch_id = $this->input->post('branch');
        $datetime = date('Y-m-d H:i:s');
        $code = $this->input->post('code');
        $data['code']        = $code;
        $data['total']       = $this->input->post('ttl');
        $data['branch_id']   = $branch_id;
        $data['datetime']    = $datetime;
        $data['responsable'] = $this->session->userdata('login_user_id');

        $product    = $this->input->post('product');
        $expiration = $this->input->post('expiration');
        $amount     = $this->input->post('amount');
        $price_buy  = $this->input->post('price_buy');
        $discount   = $this->input->post('discount');
        $sub        = $this->input->post('sub');

        $num_products = sizeof($product);

        $products = array();
        for ($i=0; $i < $num_products ; $i++) { 
            $producto = $this->db->get_where('products',array('products_id'=>$product[$i]))->row();
            $new_products = array('product' => $product[$i], 'expiration' => $expiration[$i],'amount' => $amount[$i], 'price_buy' => $price_buy[$i], 'discount' => $discount[$i], 'sub'=>$sub[$i] );
            array_push($products, $new_products);
            if (($price_buy[$i] != "" || $price_buy[$i] != null) && ($sub[$i] != "" || $sub[$i] != null)) {
                $iva = 0;
                if (!$producto->iva) $iva = 0;
                else $iva = 1;

                if($producto->presentation == 'Caja'){
                    $id_producto = $producto->id_prod_matriz;
                    $cantidad = ($producto->cnt_prod_matriz*$amount[$i]);
                    if ($producto->cnt_prod_matriz > 0) $cost = $price_buy[$i] / $producto->cnt_prod_matriz;
                    else $cost = $price_buy[$i];
                }else{
                    $id_producto = $product[$i];
                    $cantidad = $amount[$i];
                    $cost = $price_buy[$i];
                }
                $dat2['date']         = date('Y-m-d');
                $dat2['products_id']  = $id_producto;
                $dat2['expiration']   = $expiration[$i];
                $dat2['branch_id']    = $branch_id;
                $dat2['user_id']      = $this->session->userdata('login_user_id');
                $dat2['type']         = 2;
                $dat2['provider']     = $this->db->get_where('products', array('products_id'=>$product[$i]))->row()->provider;
                $dat2['amount']       = $cantidad;
                $dat2['cost']         = $cost;
                $dat2['price']        = $this->last_price_buy($id_producto);
                $dat2['activity_ref'] = $code;
                $dat2['description']  = 'Producto';
                $dat2['iva']          = $iva;
                $this->db->insert('product_details', $dat2); 
                
                
                
                $name    = $this->db->get_where('products',array('products_id'=>$dat2['products_id']))->row()->name;
                $message = 'Ha agregado un nuevo lote de '.$name;
                $this->insert_binnacle($message);
                $this->insert_notification($message, base64_encode('admin/inventario/'), 'inventario', 'Inventario');
            }
        }

        $data['products']     = json_encode($products);
        $data['num_products'] = $num_products;
        
        $this->db->insert('increase', $data);  
        $message = 'Ha ingresado un aumento de existencia con el código '.$code;
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/inventario/'), 'ver_compras', 'Compra');
    }

    function record_loss() {
        $branch_id   = $this->input->post('branch');
        $datetime    = date('Y-m-d H:i:s');

        $product_id = $this->input->post('product');
        $cost       = $this->input->post('cost');
        $amount     = $this->input->post('amount');
        $sub        = $this->input->post('sub');

        $num_lotes = sizeof($product_id);
        $producto = array();
        $count = 0;
        
        
        for ($i=0; $i < $num_lotes ; $i++) { 
            $producto_indi =  $this->db->get_where('products',array('products_id '=>$product_id[$i]))->row();
            $iva = 0;
            if (!$producto_indi->iva) $iva = 0;
            else $iva = 1;
            $new_producto = array('product'=>$product_id[$i], 'amount'=>$amount[$i], 'price'=>$cost[$i], 'perdida'=>$sub[$i], 'iva'=>$iva);
            array_push($producto, $new_producto);
            
            $products_id_2 = 0; $cost2 = $cost[$i];
            if($producto_indi->presentation == 'Caja') {
                $products_id_2 = $product_id[$i];
                $id_produ = $producto_indi->id_prod_matriz;
                $amount2  = $amount[$i]*$producto_indi->cnt_prod_matriz;
                if($producto_indi->cnt_prod_matriz > 0) $cost2 = $cost[$i] / $producto_indi->cnt_prod_matriz;
            } else {
                $id_produ = $product_id[$i];
                $amount2  = $amount[$i];
            }
            
            $dat2['date']          = date('Y-m-d');
            $dat2['code']          = $this->input->post('code');
            $dat2['products_id']   = $id_produ;
            $dat2['user_id']       = $this->session->userdata('login_user_id');
            $dat2['type']          = 4;
            $dat2['branch_id']     = $branch_id;
            $dat2['amount']        = $amount2;
            $dat2['provider']      = $producto_indi->provider; 
            $dat2['cost']          = $cost2;
            $dat2['description']   = "Pérdida";
            $dat2['activity_ref']  = $this->input->post('code');
            $dat2['products_id_2'] = $products_id_2;
            $dat2['iva']           = $iva;
            $this->db->insert('product_details', $dat2);
            
            $this->alerta_stock($id_produ);

            $name = $producto_indi->name;
            $code_loss = $this->input->post('code');
            $message = 'Registro como perdida '.$name.', ID: '.$product_id[$i].', Código: '.$code_loss;
            $this->insert_binnacle($message);
            $this->insert_notification($message, base64_encode('admin/inventario/'), 'inventario', 'Inventario_perdida');
        }
        
        $data['code']        = $this->input->post('code');
        $data['concept']     = 'Pérdida';
        $data['origin']      = trim($this->input->post('concept'));
        $data['branch_id']   = $branch_id;
        $data['datetime']    = $datetime;
        $data['date']        = $this->input->post('date') ? date("Y-m-d", strtotime($this->input->post('date'))) : date('Y-m-d');
        $data['week']        = date('W');
        $data['month']       = date('m');
        $data['year']        = date('Y');
        $data['num_lotes']   = $num_lotes;
        $data['lotes']       = json_encode($producto);
        $data['loss']        = $this->input->post('ttl');
        $data['type']        = 2;        
        $data['responsable'] = $this->session->userdata('login_user_id');
        $this->db->insert('losse_returns', $data);
    }

    function send_email_shopping($provider_id, $code)
    {
        $provider = $this->db->get_where('provider', array('provider_id'=>$provider_id));
        if ($provider->num_rows() > 0 && ($provider->row()->email)) {

            if($this->db->get_where('settings', array('type'=>'noti_email'))->row()->description == 1){
                $correo  = $this->db->get_where('settings', array('type'=>'email'))->row()->description;
                $destino = $this->db->get_where('provider',array('provider_id'=>$provider_id))->row()->email;
                
                $msg = 'Nuevo mensaje recibido a tráves del sitio web, los datos son los siguientes: <br><br>';
                $msg .= '<b>Ingresa al siguiente link:</b><a href="'.base_url().'provider/purchase_details/'.$code.'"> Solicitud de compra </a> <br>';
                
                require("class.phpmailer.php");
                $emails = $destino;
                $mail = new PHPMailer(); 
                $mail->CharSet = 'UTF-8';
                $mail->IsHTML(true);
                $mail->IsMail();
                $mail->addReplyTo($destino);
                $mail->Subject = 'Datos de solicitud';
                $mail->SetFrom('no-reply@msbox.gt', 'Datos de solicitud');
                $mail->AddAddress($emails);
                $data = array(
                    'email_msg' => $msg,
                    'asuntico' => 'Datos de solicitud'
                );
                $mail->Body = $this->load->view('backend/mails/notify.php',$data,TRUE);
                if(!$mail->Send()) {
                    echo "Mailer Error: " . $mail->ErrorInfo;
                }
            }
        }

        if ($provider->num_rows() > 0 && ($provider->row()->whatsapp)) {
            if($this->db->get_where('settings', array('type'=>'whatsapp'))->row()->description == 1 && $this->db->get_where('settings', array('type'=>'code'))->row()->description != ''){
                $code = $this->db->get_where('settings', array('type'=>'code'))->row()->description ;
                $token  = $code;
                $phone = $this->db->get_where('provider',array('provider_id'=>$provider))->row()->whatsapp;
                $telefono = '502'.$phone;
                $mensaje = 'Ingresa al siguiente link:'.base_url().'provider/purchase_details/'.$code;
                
                $curl = curl_init();
                curl_setopt_array($curl, array(
                    CURLOPT_URL => 'https://msalerts.com/api/sendMessage',
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_ENCODING => '',
                    CURLOPT_MAXREDIRS => 10,
                    CURLOPT_TIMEOUT => '5L',
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
                    CURLOPT_CUSTOMREQUEST => 'POST',
                    CURLOPT_POSTFIELDS => 'token='.$token.'&phone='.$telefono.'&message='.urlencode($mensaje),
                    CURLOPT_HTTPHEADER => array(
                        'Content-Type: application/x-www-form-urlencoded',
                    ),
                ));
                $response = curl_exec($curl);
                $err = curl_error($curl);
                curl_close($curl);
                if ($err){
                    // Si entra en la validación ocurrió un error durante el envío.
                }else {
                    // El mensaje fue enviado correctamente
                }
        
            }
        }
    }
    
    
    function update_shopping($code)
    {
        $data['credito']     = $this->input->post('credito');
        $data['abono']       = $this->input->post('abono');
        $data['responsable'] = $this->input->post('responsable');
        $data['date']        = date("Y-m-d", strtotime($this->input->post('date')));
        $data['location']    = $this->input->post('location');
        $data['destiny']     = $this->input->post('destiny');
        $data['details']     = $this->input->post('details');
        $data['total']       = $this->input->post('ttl');
        $data['branch_id']   = $this->session->userdata('branch_id');

        $product    = $this->input->post('product');
        $provider   = $this->input->post('provider');
        $amount     = $this->input->post('amount');
        $price_buy  = $this->input->post('price_buy');
        $price_sale = $this->input->post('price_sale');
        $sub        = $this->input->post('sub');

        $num_products = sizeof($product);

        $products = array();
        for ($i=0; $i < $num_products ; $i++) { 
            $new_products = array( 'product' => $product[$i], 'provider' => $provider[$i], 'amount' => $amount[$i], 'price_buy' => $price_buy[$i], 'price_sale'=>$price_sale[$i], 'sub'=>$sub[$i] );
            array_push($products, $new_products);
            
            $data_prod['cost'] = $price_buy[$i];
            $this->db->where('products_id', $product[$i]);
            $this->db->update('products', $data_prod);
        }

        $data['products']     = json_encode($products);
        $data['num_products'] = $num_products;

        $this->db->where('code', $code);
        $this->db->update('shopping', $data);
        
        $message = 'Ha actualizado la compra con código '.$code;
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/detalles_compra/'.$code), 'ver_compras', 'Compra_update');
    }
    
    function delete_shopping($code)
    {
        $data['status']        = 0;
        $this->db->where('code', $code);
        $this->db->update('shopping', $data);

        $this->db->where('table_reference', 'shopping');
        $this->db->where('reference_id', $code);
        $this->db->delete('expense');
        
        $message = 'Ha elimado la compra con código: '.$code;
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/compras/'), 'ver_compras', 'Compra_eliminada');
    }

    function ensure_shopping_parent_code()
    {
        if (!$this->db->field_exists('parent_code', 'shopping')) {
            $this->db->query("ALTER TABLE `shopping` ADD COLUMN `parent_code` VARCHAR(40) NULL DEFAULT NULL AFTER `code`");
            $idx = $this->db->query("SHOW INDEX FROM `shopping` WHERE Key_name = 'idx_shopping_parent_code'");
            if ($idx->num_rows() == 0) {
                $this->db->query("ALTER TABLE `shopping` ADD INDEX `idx_shopping_parent_code` (`parent_code`)");
            }
        }
        if (!$this->db->field_exists('allocations_json', 'shopping')) {
            $this->db->query("ALTER TABLE `shopping` ADD COLUMN `allocations_json` TEXT NULL AFTER `products`");
        }
        if (!$this->db->field_exists('descuento', 'shopping')) {
            $this->db->query("ALTER TABLE `shopping` ADD COLUMN `descuento` DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER `total`");
        }
    }

    function get_shopping_children($parent_code)
    {
        $this->ensure_shopping_parent_code();
        return $this->db->order_by('shopping_id', 'ASC')
            ->get_where('shopping', array('parent_code' => $parent_code, 'status' => 1))
            ->result_array();
    }

    /**
     * Asegura fila en `request` para completar compra (nueva_compra_s).
     * Si solo existe en shopping (p.ej. subórdenes), la crea con el formato esperado.
     */
    function ensure_request_from_shopping($code)
    {
        $code = trim((string) $code);
        if ($code === '') return false;

        $existing = $this->db->get_where('request', array('code' => $code));
        if ($existing->num_rows() > 0) {
            return $existing;
        }

        $shopping = $this->db->get_where('shopping', array('code' => $code, 'status' => 1))->row();
        if (!$shopping) {
            return false;
        }

        $raw = json_decode($shopping->products, true);
        if (!is_array($raw)) $raw = array();

        $products_request = array();
        foreach ($raw as $p) {
            $qty = isset($p['amount_give']) ? floatval($p['amount_give'])
                : (isset($p['amount']) ? floatval($p['amount']) : 0);
            $req_qty = isset($p['amount_request']) ? floatval($p['amount_request']) : $qty;
            $price = isset($p['price_buy']) ? floatval($p['price_buy']) : 0;
            $sub = isset($p['sub']) ? floatval($p['sub']) : round($qty * $price, 2);
            $available = isset($p['available']) ? (int)$p['available'] : 1;
            if ($qty <= 0 && $available !== 1) continue;

            $products_request[] = array(
                'product' => (int)$p['product'],
                'available' => $available ? 1 : 0,
                'amount_request' => $req_qty > 0 ? $req_qty : $qty,
                'amount_give' => $qty > 0 ? $qty : $req_qty,
                'price_buy' => $price,
                'sub' => $sub
            );
        }

        $data = array(
            'code' => $code,
            'responsable' => $shopping->responsable,
            'date_request' => !empty($shopping->date_request) ? $shopping->date_request : date('Y-m-d'),
            'date' => !empty($shopping->date) ? $shopping->date : date('Y-m-d'),
            'address' => '',
            'details' => isset($shopping->details) ? $shopping->details : '',
            'note' => '',
            'total' => $shopping->total,
            'location' => $shopping->location,
            'destiny' => isset($shopping->destiny) && $shopping->destiny !== '' && $shopping->destiny !== null
                ? $shopping->destiny : $shopping->location,
            'provider' => $shopping->provider,
            'products' => json_encode($products_request),
            'num_products' => count($products_request)
        );
        $this->db->insert('request', $data);

        return $this->db->get_where('request', array('code' => $code));
    }

    function change_shopping_provider($code)
    {
        $code = trim((string) $code);
        $provider_id = (int) $this->input->post('provider');
        if ($code === '' || $provider_id <= 0) {
            return false;
        }

        $shopping = $this->db->get_where('shopping', array('code' => $code))->row();
        if (!$shopping) {
            return false;
        }

        $provider = $this->db->get_where('provider', array('provider_id' => $provider_id, 'status' => 1))->row();
        if (!$provider) {
            return false;
        }

        $old_provider = (int) $shopping->provider;
        $data = array('provider' => $provider_id);

        // Si aún no está completada, vuelve a solicitud para cotizar con el nuevo proveedor
        if ((int) $shopping->type !== 1) {
            $data['type'] = 3;
        }

        $this->db->where('code', $code);
        $this->db->update('shopping', $data);

        $request = $this->db->get_where('request', array('code' => $code));
        if ($request->num_rows() > 0) {
            $this->db->where('code', $code);
            $this->db->update('request', array('provider' => $provider_id));
        }

        $old_name = $old_provider > 0
            ? $this->db->get_where('provider', array('provider_id' => $old_provider))->row()->name
            : 'Sin proveedor';
        $message = 'Cambió el proveedor de la compra '.$code.' de '.$old_name.' a '.$provider->name;
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/detalles_compra/'.$code), 'ver_compras', 'Compra_update');

        return true;
    }

    /**
     * Divide una solicitud madre en subórdenes (type=2) por proveedor.
     * Permite partir cantidades del mismo producto entre varios proveedores.
     * @return array|false { children: [codes...], message }
     */
    function split_shopping_by_providers($code)
    {
        $this->ensure_shopping_parent_code();
        $code = trim((string) $code);
        $madre = $this->db->get_where('shopping', array('code' => $code))->row();
        if (!$madre || (int)$madre->type === 1) {
            return false;
        }

        // No permitir reasignar si ya hay subórdenes o snapshot de asignación
        $hijas = $this->get_shopping_children($code);
        if (!empty($hijas)) {
            return array('error' => 'Esta solicitud ya fue asignada y tiene subórdenes. No se puede volver a dividir.');
        }
        if (!empty($madre->allocations_json)) {
            $prev = json_decode($madre->allocations_json, true);
            if (is_array($prev) && !empty($prev['children'])) {
                return array('error' => 'Esta solicitud ya fue asignada. No se puede volver a dividir.');
            }
        }

        $products_post = $this->input->post('product');
        $providers_post = $this->input->post('provider');
        $amounts_post = $this->input->post('amount');
        $prices_post = $this->input->post('price_buy');
        $subs_post = $this->input->post('sub');

        if (!is_array($products_post) || empty($products_post)) {
            return array('error' => 'No hay asignaciones para procesar.');
        }

        $original = json_decode($madre->products, true);
        if (!is_array($original)) {
            $original = array();
        }
        $requested = array();
        foreach ($original as $op) {
            $pid = (int)$op['product'];
            if (!isset($requested[$pid])) $requested[$pid] = 0;
            $requested[$pid] += floatval(isset($op['amount']) ? $op['amount'] : 0);
        }

        $allocated = array();
        $rows = array();
        $n = count($products_post);
        for ($i = 0; $i < $n; $i++) {
            $pid = (int)$products_post[$i];
            $provid = (int)(isset($providers_post[$i]) ? $providers_post[$i] : 0);
            $qty = floatval(isset($amounts_post[$i]) ? $amounts_post[$i] : 0);
            $price = floatval(isset($prices_post[$i]) ? $prices_post[$i] : 0);
            $sub = isset($subs_post[$i]) && $subs_post[$i] !== ''
                ? floatval($subs_post[$i])
                : round($qty * $price, 2);

            if ($pid <= 0 || $provid <= 0 || $qty <= 0) {
                continue;
            }
            $prov = $this->db->get_where('provider', array('provider_id' => $provid, 'status' => 1))->row();
            if (!$prov) {
                return array('error' => 'Proveedor inválido en una asignación.');
            }

            if (!isset($allocated[$pid])) $allocated[$pid] = 0;
            $allocated[$pid] += $qty;

            $rows[] = array(
                'product' => $pid,
                'provider' => $provid,
                'amount' => $qty,
                'price_buy' => $price,
                'sub' => $sub,
                'expiration' => ''
            );
        }

        if (empty($rows)) {
            return array('error' => 'No hay asignaciones válidas.');
        }

        // Validar que las cantidades cuadren al 100%
        foreach ($requested as $pid => $req_qty) {
            $got = isset($allocated[$pid]) ? $allocated[$pid] : 0;
            if (abs($got - $req_qty) > 0.0001) {
                $pname = $this->db->get_where('products', array('products_id' => $pid))->row();
                $name = $pname ? $pname->name : ('ID '.$pid);
                return array('error' => 'La cantidad asignada de "'.$name.'" ('.$got.') no coincide con la solicitada ('.$req_qty.').');
            }
        }
        foreach ($allocated as $pid => $got) {
            if (!isset($requested[$pid])) {
                return array('error' => 'Hay un producto asignado que no pertenece a la solicitud.');
            }
        }

        // Agrupar por proveedor
        $groups = array();
        foreach ($rows as $r) {
            $provid = $r['provider'];
            if (!isset($groups[$provid])) {
                $groups[$provid] = array('products' => array(), 'total' => 0);
            }
            $groups[$provid]['products'][] = array(
                'product' => $r['product'],
                'amount' => $r['amount'],
                'price_buy' => $r['price_buy'],
                'discount' => 0,
                'sub' => $r['sub'],
                'expiration' => $r['expiration']
            );
            $groups[$provid]['total'] += floatval($r['sub']);
        }

        $child_codes = array();
        $datetime = date('Y-m-d H:i:s');
        foreach ($groups as $provid => $group) {
            $child_code = $this->getCodeCompra();
            // Evitar colisión improbable
            while ($this->db->get_where('shopping', array('code' => $child_code))->num_rows() > 0) {
                $child_code = $this->getCodeCompra();
            }

            $child = array(
                'code' => $child_code,
                'parent_code' => $code,
                'type' => 2,
                'provider' => $provid,
                'responsable' => $madre->responsable,
                'date' => date('Y-m-d'),
                'date_request' => isset($madre->date_request) ? $madre->date_request : date('Y-m-d'),
                'location' => $madre->location,
                'destiny' => $madre->destiny,
                'details' => trim(($madre->details ? $madre->details.' ' : '').'Suborden de '.$code),
                'total' => round($group['total'], 2),
                'products' => json_encode($group['products']),
                'num_products' => count($group['products']),
                'branch_id' => $madre->branch_id,
                'datetime' => $datetime,
                'status' => 1,
                'credito' => isset($madre->credito) ? $madre->credito : 0,
                'dias_credito' => isset($madre->dias_credito) ? $madre->dias_credito : 0,
                'promocion' => isset($madre->promocion) ? $madre->promocion : 0,
                'chk_factura' => isset($madre->chk_factura) ? $madre->chk_factura : 0,
                'factura' => isset($madre->factura) ? $madre->factura : ''
            );
            $this->db->insert('shopping', $child);

            // request requerido por nueva_compra_s / complete_shopping
            $req_products = array();
            foreach ($group['products'] as $gp) {
                $req_products[] = array(
                    'product' => $gp['product'],
                    'available' => 1,
                    'amount_request' => $gp['amount'],
                    'amount_give' => $gp['amount'],
                    'price_buy' => $gp['price_buy'],
                    'sub' => $gp['sub']
                );
            }
            $this->db->insert('request', array(
                'code' => $child_code,
                'responsable' => $madre->responsable,
                'date_request' => isset($madre->date_request) ? $madre->date_request : date('Y-m-d'),
                'date' => date('Y-m-d'),
                'address' => '',
                'details' => trim(($madre->details ? $madre->details.' ' : '').'Suborden de '.$code),
                'note' => '',
                'total' => round($group['total'], 2),
                'location' => $madre->location,
                'destiny' => isset($madre->destiny) && $madre->destiny !== '' && $madre->destiny !== null
                    ? $madre->destiny : $madre->location,
                'provider' => $provid,
                'products' => json_encode($req_products),
                'num_products' => count($req_products)
            ));

            $child_codes[] = $child_code;
        }

        // Snapshot de asignaciones en la madre (historial) sin borrar productos originales
        $upd = array(
            'type' => 3,
            'allocations_json' => json_encode(array(
                'allocations' => $rows,
                'children' => $child_codes,
                'split_at' => $datetime
            )),
            'details' => trim(($madre->details ? $madre->details."\n" : '').'Dividida en subórdenes: '.implode(', ', $child_codes)),
        );
        $this->db->where('code', $code);
        $this->db->update('shopping', $upd);

        $message = 'Dividió la solicitud '.$code.' en '.count($child_codes).' subórdenes: '.implode(', ', $child_codes);
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/detalles_compra/'.$code), 'ver_compras', 'Compra_update');

        return array('children' => $child_codes, 'message' => $message);
    }

    function complete_shopping($code)
    {
        $branch_id = $this->session->userdata('branch_id');
        $datetime = date('Y-m-d H:i:s');
        $credito = $this->input->post('credito');
        $destino = $this->input->post('location');
        $md5 = str_replace(' ', '', date('Y m d H i s'));

        $data = array();
        $data['datetime']    = $datetime;
        $data['type']        = 1;
        $data['factura']     = $this->input->post('factura');
        $data['chk_factura'] = $this->input->post('chk_factura') ? 1 : 0;
        $data['responsable'] = $this->input->post('responsable');
        $data['date']        = $this->input->post('date') ? date("Y-m-d", strtotime($this->input->post('date'))) : date('Y-m-d');
        $data['location']    = $destino;
        $data['destiny']     = $destino;
        $data['details']     = $this->input->post('details');
        $this->ensure_shopping_parent_code();
        $descuento = max(0, floatval($this->input->post('descuento')));
        $subtotal_post = floatval($this->input->post('subtotal'));
        $ttl_post = floatval($this->input->post('ttl'));
        if ($subtotal_post > 0 && $descuento > $subtotal_post) {
            $descuento = $subtotal_post;
        }
        // Preferir total neto calculado: subtotal - descuento
        if ($subtotal_post > 0) {
            $ttl_post = round($subtotal_post - $descuento, 2);
        }
        $data['descuento']   = round($descuento, 2);
        $data['total']       = round($ttl_post, 2);
        $data['promocion']   = $this->input->post('promocion') ? 1 : 0;
        $provider_id = $this->input->post('provider');
        if ($provider_id == "" || $provider_id == null) $provider_id = 0;
        $data['provider'] = $provider_id;

        $shop_date = !empty($data['date']) ? $data['date'] : date('Y-m-d');
        if ($credito == 1) {
            $data['credito'] = 1;
            $credit_terms = $this->build_shopping_credit_terms(true, $shop_date);
            $data['dias_credito'] = $credit_terms['dias_credito'];
            $data['date_due'] = $credit_terms['date_due'];
        } else {
            $data['credito'] = 0;
            $credit_terms = $this->build_shopping_credit_terms(false);
            $data['dias_credito'] = $credit_terms['dias_credito'];
            $data['date_due'] = $credit_terms['date_due'];
        }

        if ($_FILES["factura_img"]["name"] != '') {
            $data["factura_img"] = $md5.str_replace(' ', '', $_FILES["factura_img"]["name"]);
            if ($_FILES["factura_img"]["type"] == 'application/pdf') {
                $data["factura_file"] = 'pdf';
            } else {
                $data["factura_file"] = 'image';
            }
        }

        $this->db->where('code', $code);
        $this->db->update('shopping', $data);

        $message = 'Ha completado una compra con código: '.$code;
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/detalles_compra/'.$code), 'ver_compras', 'Compra_completa');

        $expiration = $this->input->post('expiration');
        $price_buy_post = $this->input->post('price_buy');

        $request = $this->db->get_where('request', array('code'=>$code))->result_array();
        foreach ($request as $row) {
            for ($i=0; $i < $row['num_products'] ; $i++){
                if ($row['products'] != "" || $row['products'] != null) {
                    $pro = json_decode($row['products'],true);
                } else {
                    $pro = array();
                }
                if (!isset($pro[$i]) || $pro[$i]['available'] != 1) continue;

                $id_product = $pro[$i]['product'];
                $amount = $pro[$i]['amount_give'];
                $cost = isset($price_buy_post[$i]) && $price_buy_post[$i] !== '' ? $price_buy_post[$i] : $pro[$i]['price_buy'];
                $prod = $this->db->get_where('products', array('products_id'=>$pro[$i]['product']))->row_array();
                $iva = empty($prod['iva']) ? 0 : 1;

                if ($prod['presentation'] == 'Caja') {
                    $id_product = $prod['id_prod_matriz'];
                    $amount = $pro[$i]['amount_give']*$prod['cnt_prod_matriz'];
                    if ($prod['cnt_prod_matriz'] > 0) $cost = $cost / $prod['cnt_prod_matriz'];
                }

                $dat2 = array();
                $dat2['date']         = $data['date'];
                $dat2['products_id']  = $id_product;
                $dat2['expiration']   = $expiration[$i];
                $dat2['branch_id']    = $destino;
                $dat2['user_id']      = $this->session->userdata('login_user_id');
                $dat2['type']         = 2;
                $dat2['provider']     = $prod['provider'];
                $dat2['amount']       = $amount;
                $dat2['cost']         = $cost;
                $dat2['price']        = $this->last_price($id_product, $destino);
                $dat2['activity_ref'] = $code;
                $dat2['description']  = 'Compra';
                $dat2['iva']          = $iva;
                $dat2['status']       = 1;
                $this->db->insert('product_details', $dat2);

                $name = $this->db->get_where('products',array('products_id'=>$id_product))->row()->name;
                $message = 'Ha agregado un nuevo lote de '.$name;
                $this->insert_binnacle($message);
                $this->insert_notification($message, base64_encode('admin/inventario/'), 'inventario', 'Inventario');

                $dat_lote = array();
                $dat_lote['code'] = $code;
                $dat_lote['id_producto']= $id_product;
                $dat_lote['fecha'] = $data['date'];
                $dat_lote['fecha_vencimiento']= $expiration[$i];
                $dat_lote['transaccion']= 'Compra';
                $dat_lote['cantidad'] = $amount;
                $dat_lote['existencia'] = $amount;
                $dat_lote['precio'] = $cost;
                $dat_lote['branch_id'] = $destino;
                $dat_lote['chk_factura'] = $data['chk_factura'];
                $this->db->insert('lotes', $dat_lote);

                // Promedio ponderado con lotes (incluye esta compra) y actualiza products.cost
                $this->recalculate_product_average_cost_from_lotes(
                    $id_product,
                    $pro[$i]['product'],
                    ($prod['presentation'] == 'Caja'),
                    $prod['cnt_prod_matriz'],
                    $cost
                );
            }
        }

        if ($credito != 1) {
            $dat3 = array();
            $dat3['amount'] = $this->input->post('ttl');
            $dat3['origin'] = $this->input->post('origin');
            if ($dat3['origin'] == 0) {
                $cuenta = $this->db->get_where('account_bank', array('bank_id' => $dat3['origin'],'branch_id' => $branch_id,'status'=> 1))->row_array();
            } else {
                $cuenta = $this->db->get_where('account_bank', array('account_bank_id' => $dat3['origin']))->row_array();
            }
            if ($cuenta) {
                $saldo = $cuenta['current_balance'] - $dat3['amount'];
                $dat3['saldo_inicial'] = $cuenta['current_balance'];
                $dat3['nuevo_saldo']   = $saldo;
                $dat4['current_balance'] = $saldo;
                $this->db->where('account_bank_id', $cuenta['account_bank_id']);
                $this->db->update('account_bank', $dat4);
            }

            if ($_FILES["factura_img"]["name"] != '') {
                $dat3["factura_img"] = $md5.str_replace(' ', '', $_FILES["factura_img"]["name"]);
                if ($_FILES["factura_img"]["type"]=='application/pdf') {
                    $dat3["factura_type"] = 'pdf';
                } else {
                    $dat3["factura_type"] = 'image';
                }
            }

            $dat3['datetime'] = $datetime;
            $dat3['status'] = 1;
            $dat3['responsable'] = $this->input->post('responsable');
            $dat3['details'] = trim($this->input->post('details').' '.$this->input->post('note'));
            $dat3['date'] = $data['date'];
            $this->db->where('reference_id', $code);
            $this->db->where('table_reference', 'shopping');
            $this->db->update('expense', $dat3);

            $expense = $this->db->get_where('expense', array('reference_id'=>$code,'table_reference'=>'shopping'))->row_array();
            if ($expense) {
                $message = 'Ha ingresado un nuevo gasto con id: '.$expense['expense_id'].' y con un total de: '.$dat3['amount'];
                $this->insert_binnacle($message);
                $this->insert_notification($message, base64_encode('admin/egresos/'), 'ver_egresos', 'Egreso');
            }
        }

        if ($_FILES["factura_img"]["name"] != '') {
            move_uploaded_file($_FILES["factura_img"]["tmp_name"], 'uploads/vouchers/' . $md5.str_replace(" ", "", $_FILES["factura_img"]["name"]));
        }
    }
    
    
    function insert_binnacle($message)
    {
        $binnacle['message']        = '<b>'.$this->getName($this->session->userdata('login_type'), $this->session->userdata('login_user_id')).'</b> '.$message;
        $binnacle['date']           = date('Y-m-d H:i:s');
        $binnacle['branch_id']      = $this->session->userdata('branch_id');
        $binnacle['user_id']        = $this->session->userdata('login_user_id');
        $binnacle['user_type']      = $this->session->userdata('login_type');
        $this->db->insert('binnacle', $binnacle);  
    }
    
    function insert_notification($message='', $url='', $permiso='', $type='', $id='')
    {
        $url_decode = base64_decode($url);
        if ($id != '') {
            $users = $this->db->query("SELECT * FROM `admin` WHERE status = 1 AND admin_id = $id")->result_array();
        }
        else{
            $users = $this->db->query("SELECT a.admin_id, a.job, j.job_id, a.type, j.permissions FROM `admin` AS a LEFT JOIN `job` AS j on a.job = j.job_id WHERE a.status = 1 ")->result_array();
        }

        foreach ($users as $us) {
            $permisos = unserialize($us['permissions']);
            $branchs = unserialize($us['sucursal']);
            if ($us['type'] == 1 || $permisos[$permiso] == 1 || $id != '') {
                $notificacion['notify']          = '<b>'.$this->getName($this->session->userdata('login_type'), $this->session->userdata('login_user_id')).'</b> '.$message;
                $notificacion['date']            = date('Y-m-d H:i:s');
                $notificacion['branch_id']       = $branchs[0];
                $notificacion['user_id']         = $us['admin_id'];
                $notificacion['user_type']       = $us['type'];
                $notificacion['type']            = $type;
                $notificacion['categoria']       = $category;
                $notificacion['url']             = $url_decode;
                $notificacion['original_id']     = $this->session->userdata('login_user_id');
                $notificacion['original_type']   = $this->session->userdata('login_user_type');
                $notificacion['original_branch'] = $this->session->userdata('branch_id');
                $this->db->insert('notificacion', $notificacion);
            }
        }
    }

    function read_notificacion($not_id='')
    {
        $data['readed'] = 1;
        $this->db->where('notificacion_id', $not_id);
        $this->db->update('notificacion', $data);
    }
    
    function get_categories()
    {
        $branch_id = $this->session->userdata('branch_id');
        return $this->db->order_by('name', 'ASC')->get_where('categories', array('status' => 1));
    }

    function get_types_product()
    {
        return $this->db->get_where('type_product', array('status' => 1));
    }
    function get_class_product()
    {
        return $this->db->get_where('class_product', array('status' => 1));
    }

    function get_proveedores()
    {   
        $branch_id = $this->session->userdata('branch_id');
        return $this->db->get_where('provider', array('branch_id'=>$branch_id));
    }

    function get_clientes()
    {   
        $branch_id = $this->session->userdata('branch_id');
        return $this->db->get_where('client', array('branch_id'=>$branch_id));
    }
    
    function get_clients()
    {   
        return $this->db->get_where('client', array('status'=>1));
    }
    
    
    public function downloadExcelCategories()
    {
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', 'ID');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Nombre');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Cantidad de Productos');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Descripción');
        
        foreach(range('A','D') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a = 2; $b =2; $c =2; $d =2;

        $query = $this->get_categories();
        foreach($query->result_array() as $row)
        {
            $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $row['category_id']);
            $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $row['name']);
            $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, count($this->db->get_where('products', array('category' => $row['category_id']))->result_array()));
            $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, $row['description']);
        }
       
        $objPHPExcel->getActiveSheet()->setTitle('Categorias_de_Producto');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="categorias_'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }
    
    
    public function downloadExcelTypesProduct()
    {
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', 'ID');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Nombre');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Cantidad de Productos');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Descripción');
        
        foreach(range('A','D') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a = 2; $b =2; $c =2; $d =2;

        $query = $this->get_types_product();
        foreach($query->result_array() as $row)
        {
            $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $row['type_product_id']);
            $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $row['name']);
            $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, count($this->db->get_where('products', array('type_product_id' => $row['type_product_id']))->result_array()));
            $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, $row['description']);
        }
       
        $objPHPExcel->getActiveSheet()->setTitle('Tipos_de_Producto');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="tipos_productos_'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }
    
    public function downloadExcelMarks()
    {
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', 'ID');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Nombre');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Cantidad de Productos');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Descripción');
        
        foreach(range('A','D') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a = 2; $b =2; $c =2; $d =2;

        $query = $this->get_mark();
        foreach($query->result_array() as $row)
        {
            $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $row['mark_id']);
            $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $row['name']);
            $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, count($this->db->get_where('products', array('mark' => $row['mark_id']))->result_array()));
            $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, $row['description']);
        }
       
        $objPHPExcel->getActiveSheet()->setTitle('Marcas_de_Producto');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="marcas_'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }
    
    public function downloadExcelAccountBanks()
    {
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', 'ID');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Nombre de la cuenta');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'No. Cuenta');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Banco');
        $objPHPExcel->getActiveSheet()->setCellValue('E1', 'Tipo cuenta');
        $objPHPExcel->getActiveSheet()->setCellValue('F1', 'Moneda');
        $objPHPExcel->getActiveSheet()->setCellValue('G1', 'Saldo actual');
        $objPHPExcel->getActiveSheet()->setCellValue('H1', 'Sucursal');
        
        foreach(range('A','G') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a = 2; $b =2; $c =2; $d =2; $e =2; $f =2; $g =2; $h =2;

        $branch_id = $this->session->userdata('branch_id');

        $this->db->where("status",1);
        $this->db->group_start();
        $this->db->where('branch_id',$branch_id);
        $this->db->or_where('branch_id',0);
        $this->db->group_end(); 
        $query = $this->db->get('account_bank');
        foreach($query->result_array() as $row)
        {
            $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $row['account_bank_id']);
            $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $row['name_account']);
            $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, $row['no_account']);
            $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, $this->db->get_where('bank', array('bank_id' => $row['bank_id']))->row()->name);
            $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, $row['type']);
            $objPHPExcel->getActiveSheet()->setCellValue('F'.$f++, $row['currency']);
            $objPHPExcel->getActiveSheet()->setCellValue('G'.$g++, number_format($row['current_balance'],2,'.',','));
            $objPHPExcel->getActiveSheet()->setCellValue('H'.$h++, $this->db->get_where('branch', array('branch_id' => $row['branch_id']))->row()->name);
        }
       
        $objPHPExcel->getActiveSheet()->setTitle('Cuentas_Bancarias');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="cuentas_bancarias'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }
    
    public function downloadExcelTransports()
    {
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', 'ID');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Transporte');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Placas');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Recorrido actual');
        $objPHPExcel->getActiveSheet()->setCellValue('E1', 'Responsable');
        $objPHPExcel->getActiveSheet()->setCellValue('F1', 'Próximo servicio');
        $objPHPExcel->getActiveSheet()->setCellValue('G1', 'Notas');
        $objPHPExcel->getActiveSheet()->setCellValue('H1', 'Estado');
        
        foreach(range('A','H') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a = 2; $b =2; $c =2; $d =2; $e =2; $f =2; $g =2;$h =2;

        $query = $this->get_transports();
        foreach($query->result_array() as $row)
        {
            $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $row['transport_id']);
            $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $row['name']);
            $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, $row['license_plate']);
            $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, number_format($row['km'], '2', '.', ',').' km.');
            $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, $this->crud_model->getName('admin', $row['responsable']));
            $objPHPExcel->getActiveSheet()->setCellValue('F'.$f++, date('d M, Y', strtotime($row['next_service'])));
            $objPHPExcel->getActiveSheet()->setCellValue('G'.$g++, $row['notes']);
            if($row['status'] == 1)
            {
                $objPHPExcel->getActiveSheet()->setCellValue('H'.$h++, 'Disponible');    
            }
            else
            {
                $objPHPExcel->getActiveSheet()->setCellValue('H'.$h++, 'En ruta');
            }
        }
       
        $objPHPExcel->getActiveSheet()->setTitle('Transportes');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="transportes_'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }
    
    public function downloadExcelTransportServices()
    {
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', 'ID');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Transporte');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Fecha');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Próximo servicio');
        $objPHPExcel->getActiveSheet()->setCellValue('E1', 'Método de pago');
        $objPHPExcel->getActiveSheet()->setCellValue('F1', 'Precio');
        $objPHPExcel->getActiveSheet()->setCellValue('G1', 'Lugar de Servicio');
        $objPHPExcel->getActiveSheet()->setCellValue('H1', 'Responsable');
        $objPHPExcel->getActiveSheet()->setCellValue('I1', 'Detalles');
        
        $moneda = $this->crud_model->get_info("moneda");
        
        foreach(range('A','I') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a = 2; $b =2; $c =2; $d =2; $e =2; $f =2; $g =2;$h =2; $i =2;
        $price_format = '';

        $query = $this->get_transportservices();
        foreach($query->result_array() as $row)
        {
            $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $row['service_transport_id']);
            $transporte = '';
            if($row['transport_id']){
                $vehiculo = $this->db->get_where('transport', array('transport_id' => $row['transport_id']))->row_array();
                $transporte = $vehiculo['name'].' - '.$vehiculo['license_plate'];
            }
            elseif($row['company_id']){
                $company = $this->db->get_where('delivery_company', array('delivery_company_id' => $row['company_id']))->row_array();
                $transporte = $company['name'].' - '.$row['code'];
            }
            $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $transporte);
            $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, date('d M, Y', strtotime($row['date'])));
            $next_service = '';
            if ($row['next_service']) {
                $next_service = date('d M, Y', strtotime($row['next_service']));
            }
            else{
                $next_service = 'No definido';
            }
            $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, $next_service);
            if ($row['payment_method'] == 0) $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, 'Efectivo');
            if ($row['payment_method'] == 1) $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, 'Cheque');
            if ($row['payment_method'] == 2) $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, 'Tarjeta Débito');
            if ($row['payment_method'] == 3) $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, 'Transferencia');
            $price_format = number_format($row['price'],2,'.',',');
            $objPHPExcel->getActiveSheet()->setCellValue('F'.$f++, $moneda.$price_format);
            $objPHPExcel->getActiveSheet()->setCellValue('G'.$g++, $row['place_service']);
            $objPHPExcel->getActiveSheet()->setCellValue('H'.$h++, $this->getName('admin', $row['responsable']));
            $objPHPExcel->getActiveSheet()->setCellValue('I'.$i++, $row['details']);
        }
       
        $objPHPExcel->getActiveSheet()->setTitle('Servicio_transportes');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="servicio_de_transportes_'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }
    
    public function downloadExcelTransfers($ini,$fin)
    {
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', 'ID');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Fecha');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Desde');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Hacia');
        $objPHPExcel->getActiveSheet()->setCellValue('E1', 'Cantidad');
        
        
        foreach(range('A','E') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a = 2; $b =2; $c =2; $d =2; $e =2;

        $query = $this->get_transfer3($ini,$fin);
        foreach($query->result_array() as $row)
        {
            setlocale(LC_TIME, "spanish");
            $Nueva_Fecha = date("d-m-Y", strtotime( $row['date'] ));
            $Mes_Anyo = strftime("%m/%d/%Y", strtotime($Nueva_Fecha)); 
            if ($row['branch_id'] == 0) {
                $sucursal = "Bodega";
            }
            else{
                $sucursal = $this->db->get_where('branch',array('branch_id'=>$row['branch_id']))->row()->name;
            }
            if ($row['branch_id2'] == 0) {
                $sucursal2 = "Bodega";
            }
            else{
                $sucursal2 = $this->db->get_where('branch',array('branch_id'=>$row['branch_id2']))->row()->name;
            }

            $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $row['code_traslado']);
            $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $Mes_Anyo);
            $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, $sucursal);
            $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, $sucursal2);
            $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, $row['cantidad_prod']);
        }
       
        $objPHPExcel->getActiveSheet()->setTitle('Traslados');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="traslados_'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }

    public function downloadExcelBodega()
    {
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', 'ID');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Producto');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Categoría');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Stock');
        $objPHPExcel->getActiveSheet()->setCellValue('E1', 'Variantes');
        $objPHPExcel->getActiveSheet()->setCellValue('F1', 'Precio');
        $objPHPExcel->getActiveSheet()->setCellValue('G1', 'Costo');

        foreach(range('A','G') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a=2; $b=2; $c=2; $d=2; $e=2; $f=2; $g=2; $h=2; $i=2; $j=2; $k=2; $l=2; $m=2; $n=2;

        $query = $this->get_bodega();
        $rr = 1;
        foreach($query->result_array() as $row)
        {
            if($row['variantes']==1){$vt='Si';}else{$vt='No';}
            
            $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $rr++);
            $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $row['name']);
            $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, $this->db->get_where('categories', array('category_id' => $row['category']))->row()->name );
            $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, $row['stock']);
            $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, $vt );
            $objPHPExcel->getActiveSheet()->setCellValue('F'.$f++, $row['price_buy']);
            $objPHPExcel->getActiveSheet()->setCellValue('G'.$g++, $row['price_sale']);
        }

        $objPHPExcel->getActiveSheet()->setTitle('Bodega');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="Bodega_'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }

    public function downloadExcelInventario()
    {
        ini_set('memory_limit', '2G');
        $branch_id      = $this->input->post('branch_id');
        log_message('error','branch'.$branch_id);
        $objPHPExcel    = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        
        $objPHPExcel->getActiveSheet()->setCellValue('A1', 'Codigo');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Producto');
        if($this->input->post('branch_id') == 0){
            $objPHPExcel->getActiveSheet()->setCellValue('C1', 'En Bodega');
        }
        else{
            $objPHPExcel->getActiveSheet()->setCellValue('C1', $this->db->get_where('branch', array('branch_id' => $branch_id))->row()->name);
        }
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Costo');
        $objPHPExcel->getActiveSheet()->setCellValue('E1', 'Inversion');
        $objPHPExcel->getActiveSheet()->setCellValue('F1', 'AFECTO');

        foreach(range('A','F') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a=2; $b=2; $c=2; $d=2; $e=2;$f=2;
        
        $moneda     = $this->get_info("moneda");
        $tt = 0;
        
        $query = $this->db->query('select products.products_id, products.name, products.iva, products.code,products.cost, calcinvent(products.products_id, '.$branch_id.',products.id_prod_matriz, products.cnt_prod_matriz) as tienda from products where products.status = 1 and products.presentation = "Unidad" order by products.products_id desc;');
        foreach($query->result_array() as $row)
        {
            if($row['iva']!=1){
                $iva = 'NO';
            }else{$iva = 'SI'; }
            $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $row['code']);
            $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $row['name']);
            $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, $row['tienda']);
            $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, $row['cost']);
            $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, ($row['tienda']*$row['cost']));
            $objPHPExcel->getActiveSheet()->setCellValue('F'.$f++, $iva);
            $tt = $tt + ($row['tienda']*$row['cost']);
        }
        $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, 'Total');
        $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, $tt);
        $objPHPExcel->getActiveSheet()->setTitle('Inventario');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="inventario_'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        ob_end_clean();
        ob_start();
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
        exit;
    }
    
    public function downloadExcelInventario_Mark()
    {
        ini_set('memory_limit', '512M');
        set_time_limit(120);

        $branch_id = (int) $this->session->userdata('branch_id');
        $mark_id = $this->input->post('mark_id');
        if ($mark_id === null || $mark_id === '' || $mark_id === 'T') {
            $mark_id = '';
        } else {
            $mark_id = (int) $mark_id;
        }

        $tienda_label = 'En tienda';
        if ($branch_id > 0) {
            $branch_info = $this->db->select('name')->get_where('branch', array('branch_id' => $branch_id))->row();
            if ($branch_info) {
                $tienda_label = $branch_info->name;
            }
        }

        $sql = "SELECT
                    p.code,
                    p.name AS producto_nombre,
                    p.iva,
                    p.cost,
                    IFNULL(m.name, 'SIN MARCA') AS marca_nombre,
                    calcinvent(p.products_id, {$branch_id}, p.id_prod_matriz, p.cnt_prod_matriz) AS tienda,
                    calcinvent(p.products_id, 0, p.id_prod_matriz, p.cnt_prod_matriz) AS bodega
                FROM products p
                LEFT JOIN mark m ON p.mark = m.mark_id
                WHERE p.status = 1
                  AND p.presentation = 'Unidad'";
        if ($mark_id !== '') {
            $sql .= " AND p.mark = {$mark_id}";
        }
        $sql .= " ORDER BY marca_nombre ASC, p.name ASC";

        $rows = $this->db->query($sql)->result_array();

        $objPHPExcel = new PHPExcel();
        $sheet = $objPHPExcel->setActiveSheetIndex(0);

        $styleMarca = array(
            'font' => array('bold' => true, 'color' => array('rgb' => 'FFFFFF')),
            'fill' => array('type' => PHPExcel_Style_Fill::FILL_SOLID, 'color' => array('rgb' => '2C3E50')),
            'alignment' => array('horizontal' => PHPExcel_Style_Alignment::HORIZONTAL_CENTER)
        );

        $headers = array('Codigo', 'Producto', $tienda_label, 'En Bodega', 'Costo', 'Inversion', 'AFECTO');
        $sheet->fromArray($headers, null, 'A1');

        $fila = 2;
        $tt = 0;
        $current_mark = null;
        $data_block = array();

        foreach ($rows as $row) {
            $marca_actual = $row['marca_nombre'] !== '' ? $row['marca_nombre'] : 'SIN MARCA';

            if ($current_mark !== $marca_actual) {
                if (!empty($data_block)) {
                    $sheet->fromArray($data_block, null, 'A'.$fila);
                    $fila += count($data_block);
                    $data_block = array();
                }
                $current_mark = $marca_actual;
                $sheet->mergeCells("A{$fila}:G{$fila}");
                $sheet->setCellValue("A{$fila}", 'MARCA: '.strtoupper($current_mark));
                $sheet->getStyle("A{$fila}:G{$fila}")->applyFromArray($styleMarca);
                $fila++;
            }

            $tienda = (float) $row['tienda'];
            $bodega = (float) $row['bodega'];
            $cost = (float) $row['cost'];
            $inversion = ($tienda + $bodega) * $cost;
            $tt += $inversion;

            $data_block[] = array(
                $row['code'],
                $row['producto_nombre'],
                $tienda,
                $bodega,
                $cost,
                $inversion,
                ((int) $row['iva'] === 1) ? 'SI' : 'NO'
            );
        }

        if (!empty($data_block)) {
            $sheet->fromArray($data_block, null, 'A'.$fila);
            $fila += count($data_block);
        }

        foreach (range('A', 'G') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $fila++;
        $sheet->setCellValue('E'.$fila, 'TOTAL GENERAL:');
        $sheet->setCellValue('F'.$fila, $tt);
        $sheet->getStyle("E{$fila}:F{$fila}")->getFont()->setBold(true);
        $sheet->setTitle('Inventario Marcas');

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="inventario_marcas_'.date('d-m-Y').'.xlsx"');
        header('Cache-Control: max-age=0');

        $objWriter = PHPExcel_IOFactory::createWriter($objPHPExcel, 'Excel2007');
        if (ob_get_length()) {
            ob_end_clean();
        }
        $objWriter->save('php://output');
        exit;
    }
    public function downloadExcelProductos()
    {
        ini_set('memory_limit', '2G');
        $branch_id      = $this->input->post('branch_id');
        $objPHPExcel    = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        
        $objPHPExcel->getActiveSheet()->setCellValue('A1', 'Codigo');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Producto');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Costo');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Precio');
        $objPHPExcel->getActiveSheet()->setCellValue('E1', 'Precio Mayorista');
        $objPHPExcel->getActiveSheet()->setCellValue('F1', 'Precio Especial');

        foreach(range('A','E') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a=2; $b=2; $c=2; $d=2; $e=2; $f=2;$g=2;
        
        $moneda     = $this->get_info("moneda");
        
            $query = $this->db->query('select products.products_id, products.name, products.code, products.cost, products.price, products.precio_mayorista, products.farma from products where products.status = 1 order by products.products_id desc;');
        foreach($query->result_array() as $row)
        {
            $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $row['code']);
            $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $row['name']);
            $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, $row['cost']);
            $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, $row['price']);
            $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, $row['precio_mayorista']);
            $objPHPExcel->getActiveSheet()->setCellValue('F'.$f++, $row['farma']);
            
        }

        $objPHPExcel->getActiveSheet()->setTitle('Inventario');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="Productos_'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        ob_end_clean();
        ob_start();
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
        exit;
    }
    
    public function downloadExcelInventarioMark()
    {
        // Unificado con downloadExcelInventario_Mark (incluye existencia de bodega)
        $this->downloadExcelInventario_Mark();
    }
    
    public function downloadExcelProveedores()
    {
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', 'ID');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Empresa');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Encargado');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Teléfono');
        $objPHPExcel->getActiveSheet()->setCellValue('E1', 'Whatsapp');
        $objPHPExcel->getActiveSheet()->setCellValue('F1', 'Correo');
        $objPHPExcel->getActiveSheet()->setCellValue('G1', 'Dirección');
        $objPHPExcel->getActiveSheet()->setCellValue('H1', 'Nit');
        $objPHPExcel->getActiveSheet()->setCellValue('I1', 'Detalles');
        $objPHPExcel->getActiveSheet()->setCellValue('J1', 'Estado');
        
        foreach(range('A','J') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a = 2; $b =2; $c =2; $d =2; $e =2; $f =2; $g =2; $h =2; $i =2; $j =2;

        $query = $this->db->get('provider');
        $n = 1;
        foreach($query->result_array() as $row)
        {
            if ($row['status'] == 1) {
                $estado = 'Activo';
            }
            else{
                $estado = 'Inactivo';
            }

            $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $n++);
            $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $row['name']);
            $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, $row['manager']);
            $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, $row['phone']);
            $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, $row['whatsapp']);
            $objPHPExcel->getActiveSheet()->setCellValue('F'.$f++, $row['email']);
            $objPHPExcel->getActiveSheet()->setCellValue('G'.$g++, $row['address']);
            $objPHPExcel->getActiveSheet()->setCellValue('H'.$h++, $row['nit']);
            $objPHPExcel->getActiveSheet()->setCellValue('I'.$i++, $row['detail']);
            $objPHPExcel->getActiveSheet()->setCellValue('J'.$j++, $estado);
        }
       
        $objPHPExcel->getActiveSheet()->setTitle('Proveedores');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="proveedores_'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }

    public function downloadExcelClientes()
    {
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', 'ID');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Nombre');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Teléfono');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Correo');
        
        foreach(range('A','D') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a = 2; $b =2; $c =2; $d =2;

        $query = $this->get_clientes();
        $n = 1;
        foreach($query->result_array() as $row)
        {
            $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $n++);
            $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $row['name'].' '.$row['last_name']);
            $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, $row['phone']);
            $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, $row['email']);
        }
       
        $objPHPExcel->getActiveSheet()->setTitle('Clientes');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="Clientes_'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }

    public function downloadExcelActividades($ID, $date)
    {
        
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', 'ID');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Fecha');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Actividad');
        
        foreach(range('A','C') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a = 2; $b =2; $c =2; 

        $branch_id = $this->session->userdata('branch_id');

        if ($ID == '0' ) {
            $query = $this->db->query("SELECT * FROM `binnacle` WHERE date LIKE '%$date%'ORDER BY binnacle_id DESC");
        }else{
            $query = $this->db->query("SELECT * FROM `binnacle` WHERE user_id = '$ID' AND date LIKE '%$date%'ORDER BY binnacle_id DESC");
        }
        
        $n = 1;
        foreach($query->result_array() as $row)
        {
            $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $n++);
            $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $row['date']);
            $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, $row['message']);
            
        }
        $objPHPExcel->getActiveSheet()->setTitle('Actividades');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="Actividades_'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }

    public function downloadExcelEmpleados()
    {
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', 'ID');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Nombre');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Puesto');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Celular');
        $objPHPExcel->getActiveSheet()->setCellValue('E1', 'CUI');
        $objPHPExcel->getActiveSheet()->setCellValue('F1', 'Correo');
        
        foreach(range('A','F') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a=2; $b=2; $c=2; $d=2; $e=2; $f=2; 

        $branch_id = $this->session->userdata('branch_id');

        $query = $this->db->get_where('admin', array('type'=>2) );
        
        $n = 1;
        foreach($query->result_array() as $row)
        {
            $branchs = unserialize($row['sucursal']);
            if ($branchs[0] == $branch_id) {
                $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $n++);
                $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $row['name'].' '.$row['last_name']);
                $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, $row['job']);
                $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, $row['phone']);
                $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, $row['cui']);
                $objPHPExcel->getActiveSheet()->setCellValue('F'.$f++, $row['email']);
            }
        }
       
        $objPHPExcel->getActiveSheet()->setTitle('Empleados');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="Empleados_'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }

    public function downloadExcelRoles()
    {
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', 'ID');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Nombre');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Descripción');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Permisos');
        $objPHPExcel->getActiveSheet()->setCellValue('E1', 'Estado');
        
        foreach(range('A','E') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a=2; $b=2; $c=2; $d=2; $e=2;

        $query = $this->db->get('job');
        $estado = '';
        
        $n = 1;
        foreach($query->result_array() as $row)
        {
            $permisos = '';
            $permissions = unserialize($row['permissions']);
            $count = count($permissions);
            for ($i=0; $i < $count ; $i++) { 
                $permisos .= strtoupper($permissions[$i]);
                if (($i+1) != $count) {
                    $permisos .= ' | ';
                }
            }
            if ($permissions == null || $count == 0) {
                $permisos = 'Sin asignar';
            }
            if ($row['status'] == 1) {
                $estado = 'Activo';
            }
            else{
                $estado = 'Inactivo';
            }
            $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $n++);
            $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $row['name']);
            $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, $row['description']);
            $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, $permisos);
            $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, $estado);
        }
       
        $objPHPExcel->getActiveSheet()->setTitle('Roles');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="Roles_'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }

    public function downloadExcelPlanillas()
    {
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', 'Fecha de inicio');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Fecha final');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Origen');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Empleado');
        $objPHPExcel->getActiveSheet()->setCellValue('E1', 'Responsable');
        $objPHPExcel->getActiveSheet()->setCellValue('F1', 'Sueldo');
        $objPHPExcel->getActiveSheet()->setCellValue('G1', 'Adelantos');
        $objPHPExcel->getActiveSheet()->setCellValue('H1', 'Descuentos');
        $objPHPExcel->getActiveSheet()->setCellValue('I1', 'Total');
        $objPHPExcel->getActiveSheet()->setCellValue('J1', 'Notas');
        
        foreach(range('A','J') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a=2; $b=2; $c=2; $d=2; $e=2; $f=2; $g=2; $h=2; $i=2; $j=2;

        $branch_id = $this->session->userdata('branch_id');

        $query = $this->db->get_where('payroll', array('branch_id'=>$branch_id, 'status'=>1) );
        
        $n = 1;
        foreach($query->result_array() as $row)
        {
            if ($row['employee'] != "" || $row['employee'] != null) {
                $employee = json_decode($row['employee'],true);
            } else {
                $employee = array();
            } ;
            for ($z=0; $z < $row['num_employee'] ; $z++) { 
            
                $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $row['date_start']);
                $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $row['date_end']);
                $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, $this->db->get_where('bank', array('bank_id'=>$row['bank']))->row()->name);
                $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, $this->crud_model->getName('admin',$employee[$z]['employee']));
                $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, $this->crud_model->getName('admin',$row['responsable']));
                $objPHPExcel->getActiveSheet()->setCellValue('F'.$f++, $employee[$z]['salary']);
                $objPHPExcel->getActiveSheet()->setCellValue('G'.$g++, $employee[$z]['advance']);
                $objPHPExcel->getActiveSheet()->setCellValue('H'.$h++, $employee[$z]['discount']);
                $objPHPExcel->getActiveSheet()->setCellValue('I'.$i++, $employee[$z]['sub']);
                $objPHPExcel->getActiveSheet()->setCellValue('J'.$j++, $employee[$z]['note']);
            }
        }
        $objPHPExcel->getActiveSheet()->setTitle('Planillas');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="planillas_'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }


    public function downloadExcelCotizaciones()
    {
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', 'ID');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Cliente');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Celular');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Fecha');
        $objPHPExcel->getActiveSheet()->setCellValue('E1', 'Subtotal');
        $objPHPExcel->getActiveSheet()->setCellValue('F1', 'Descuento');
        $objPHPExcel->getActiveSheet()->setCellValue('G1', 'Total');
        $objPHPExcel->getActiveSheet()->setCellValue('H1', 'Estado');
        $objPHPExcel->getActiveSheet()->setCellValue('I1', 'Responsable');

        foreach(range('A','I') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a=2; $b=2; $c=2; $d=2; $e=2; $f=2; $g=2; $h=2; $i=2;

        $query = $this->get_cotizaciones();
        $rr = 1;
        foreach($query->result_array() as $row)
        {
            $hoy = date('Y-m-d') ;
            $vencimiento = $row['date_end'];
            $date1 = new DateTime($hoy);
            $date2 = new DateTime($vencimiento);
            $diff = $date1->diff($date2);
            if($date1 < $date2){
                $stado = 'válido';
            }
            elseif($diff->days == 5 || $diff->days == 4 || $diff->days == 3 || $diff->days == 2 ){
                $stado = 'Por vencer';
            }
            elseif($date1 > $date2){
                $stado = 'Vencido';
            }

            $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $rr++);
            $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $this->getName('client',$row['client_id']));
            $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, $this->db->get_where('client', array('client_id'=>$row['client_id']))->row()->phone );
            $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, $row['date_end']);
            $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, $moneda.number_format(($row['total']+$row['discount']),2,'.',','));
            $objPHPExcel->getActiveSheet()->setCellValue('F'.$f++, $row['discount'] );
            $objPHPExcel->getActiveSheet()->setCellValue('G'.$g++, $row['total'] );
            $objPHPExcel->getActiveSheet()->setCellValue('H'.$h++, $stado);
            $objPHPExcel->getActiveSheet()->setCellValue('I'.$i++, $this->getName('admin',$row['responsable']));
        }

        $objPHPExcel->getActiveSheet()->setTitle('Cotizaciones');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="cotización_'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }


    public function downloadExcelVentas($initial, $final)
    {
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', 'ID');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Fecha');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Estado');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Cliente');
        $objPHPExcel->getActiveSheet()->setCellValue('E1', 'Forma de pago');
        $objPHPExcel->getActiveSheet()->setCellValue('F1', 'Vendedor');
        $objPHPExcel->getActiveSheet()->setCellValue('G1', 'Envío');
        $objPHPExcel->getActiveSheet()->setCellValue('H1', 'Total');

        foreach(range('A','H') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a=2; $b=2; $c=2; $d=2; $e=2; $f=2; $g=2; $h=2; 
        $moneda = 'Q';
        $query = $this->get_sale_date($initial, $final);
        $rr = 1;
        $total_ventas = 0 ;
        foreach($query->result_array() as $row)
        {
            if($row['estado']==1 ){
                $stado = 'Activo';
            }elseif($row['estado']==2){
                $stado = 'Confirmado';
            }elseif($row['estado'] == 3){
                $stado = 'Anulado';
            }elseif($row['estado'] == 4){
                $stado = 'Cambio';
            } else {
                $stado = 'Aplicado/Guardado';
            }

            setlocale(LC_TIME, "spanish");
            $Nueva_Fecha = date("d-m-Y", strtotime( $row['date'] ));				
            $Mes_Anyo = strftime("%d de %B de %Y", strtotime($Nueva_Fecha));

            if($row['shipping']==1){
                $shipping ='Si';
            }else{
                $shipping = 'No';
            }

            $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $rr++);
            $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $Mes_Anyo);
            $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, $stado);
            $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, $row['name']);
            $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, $row['metodo'] );
            $objPHPExcel->getActiveSheet()->setCellValue('F'.$f++, $this->crud_model->getName('admin',$row['responsable']));
            $objPHPExcel->getActiveSheet()->setCellValue('G'.$g++, $shipping);
            $objPHPExcel->getActiveSheet()->setCellValue('H'.$h++, $moneda.number_format($row['total'],2,'.',','));
            $total_ventas = ($total_ventas + $row['total']);
        }
         $objPHPExcel->getActiveSheet()->setCellValue('H'.$h++, $moneda.number_format($total_ventas,2,'.',','));
        $objPHPExcel->getActiveSheet()->setTitle('Ventas');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="Ventas_'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }

    public function downloadExcelVentasAnuladas()
    {
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', 'ID');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Fecha');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Estado');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Cliente');
        $objPHPExcel->getActiveSheet()->setCellValue('E1', 'Forma de pago');
        $objPHPExcel->getActiveSheet()->setCellValue('F1', 'Vendedor');
        $objPHPExcel->getActiveSheet()->setCellValue('G1', 'Envío');
        $objPHPExcel->getActiveSheet()->setCellValue('H1', 'Total');

        foreach(range('A','H') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a=2; $b=2; $c=2; $d=2; $e=2; $f=2; $g=2; $h=2; 

        $query = $this->get_anulations();
        $rr = 1;
        foreach($query->result_array() as $row)
        {
            if($row['estado']==1 ){
                $stado = 'Activo';
            }elseif($row['estado']==2){
                $stado = 'Confirmado';
            }elseif($row['estado'] == 3){
                $stado = 'Anulado';
            }elseif($row['estado'] == 4){
                $stado = 'Cambio';
            }

            setlocale(LC_TIME, "spanish");
            $Nueva_Fecha = date("d-m-Y", strtotime( $row['date'] ));				
            $Mes_Anyo = strftime("%d de %B de %Y", strtotime($Nueva_Fecha));

            if($row['shipping']==1){
                $shipping ='Si';
            }else{
                $shipping = 'No';
            }

            $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $rr++);
            $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $Mes_Anyo);
            $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, $stado);
            $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, $row['name']);
            $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, $row['metodo'] );
            $objPHPExcel->getActiveSheet()->setCellValue('F'.$f++, $this->crud_model->getName('admin',$row['responsable']));
            $objPHPExcel->getActiveSheet()->setCellValue('G'.$g++, $shipping);
            $objPHPExcel->getActiveSheet()->setCellValue('H'.$h++, $moneda.number_format($row['total'],2,'.',','));
        }

        $objPHPExcel->getActiveSheet()->setTitle('Ventas');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="Anulaciones_'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }

    public function downloadExcelVentasCambiadas()
    {
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', 'ID');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Fecha');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Estado');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Cliente');
        $objPHPExcel->getActiveSheet()->setCellValue('E1', 'Forma de pago');
        $objPHPExcel->getActiveSheet()->setCellValue('F1', 'Vendedor');
        $objPHPExcel->getActiveSheet()->setCellValue('G1', 'Envío');
        $objPHPExcel->getActiveSheet()->setCellValue('H1', 'Total');

        foreach(range('A','H') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a=2; $b=2; $c=2; $d=2; $e=2; $f=2; $g=2; $h=2; 

        $query = $this->get_change();
        $rr = 1;
        foreach($query->result_array() as $row)
        {
            if($row['estado']==1 ){
                $stado = 'Activo';
            }elseif($row['estado']==2){
                $stado = 'Confirmado';
            }elseif($row['estado'] == 3){
                $stado = 'Anulado';
            }elseif($row['estado'] == 4){
                $stado = 'Cambio';
            }

            setlocale(LC_TIME, "spanish");
            $Nueva_Fecha = date("d-m-Y", strtotime( $row['date'] ));				
            $Mes_Anyo = strftime("%d de %B de %Y", strtotime($Nueva_Fecha));

            if($row['shipping']==1){
                $shipping ='Si';
            }else{
                $shipping = 'No';
            }

            $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $rr++);
            $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $Mes_Anyo);
            $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, $stado);
            $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, $row['name']);
            $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, $row['metodo'] );
            $objPHPExcel->getActiveSheet()->setCellValue('F'.$f++, $this->crud_model->getName('admin',$row['responsable']));
            $objPHPExcel->getActiveSheet()->setCellValue('G'.$g++, $shipping);
            $objPHPExcel->getActiveSheet()->setCellValue('H'.$h++, $moneda.number_format($row['total'],2,'.',','));
        }

        $objPHPExcel->getActiveSheet()->setTitle('Ventas');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="Cambios_'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }
    
    public function downloadExcelEnvios()
    {
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', 'ID');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Fecha');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Estado');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Cliente');
        $objPHPExcel->getActiveSheet()->setCellValue('E1', 'Forma de pago');
        $objPHPExcel->getActiveSheet()->setCellValue('F1', 'Vendedor');
        $objPHPExcel->getActiveSheet()->setCellValue('G1', 'Envío');
        $objPHPExcel->getActiveSheet()->setCellValue('H1', 'Costo de envío');
        $objPHPExcel->getActiveSheet()->setCellValue('I1', 'Total');

        foreach(range('A','H') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a=2; $b=2; $c=2; $d=2; $e=2; $f=2; $g=2; $h=2; $i=2;

        $query = $this->get_shippings();
        $rr = 1;
        foreach($query->result_array() as $row)
        {
            
            if($row['estado']==1 ){
                $stado = 'Activo';
            }elseif($row['estado']==2){
                $stado = 'Confirmado';
            }elseif($row['estado'] == 3){
                $stado = 'Anulado';
            }elseif($row['estado'] == 4){
                $stado = 'Cambio';
            }

            setlocale(LC_TIME, "spanish");
            $Nueva_Fecha = date("d-m-Y", strtotime( $row['date'] ));				
            $Mes_Anyo = strftime("%d de %B de %Y", strtotime($Nueva_Fecha));

            if($row['shipping']==1){
                $shipping ='Pendiente';
            } elseif($row['shipping']==0){
                $shipping = 'No';
            } elseif($row['shipping']==2){
                $shipping = 'Entregada';
            }

            $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $rr++);
            $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $Mes_Anyo);
            $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, $stado);
            $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, $row['name']);
            $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, $row['metodo'] );
            $objPHPExcel->getActiveSheet()->setCellValue('F'.$f++, $this->crud_model->getName('admin',$row['responsable']));
            $objPHPExcel->getActiveSheet()->setCellValue('G'.$g++, $shipping);
            $objPHPExcel->getActiveSheet()->setCellValue('H'.$h++, $moneda.number_format($row['shipping_cost'],2,'.',','));
            $objPHPExcel->getActiveSheet()->setCellValue('I'.$i++, $moneda.number_format($row['total'],2,'.',','));
        }

        $objPHPExcel->getActiveSheet()->setTitle('Envios Pendientes');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="Envios_pendientes'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }
    
    public function downloadExcelEntregas()
    {
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', 'ID');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Código de Entrega');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Código de Venta');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Encargado');
        $objPHPExcel->getActiveSheet()->setCellValue('E1', 'Cliente');
        $objPHPExcel->getActiveSheet()->setCellValue('F1', 'Dirección de Entrega');
        $objPHPExcel->getActiveSheet()->setCellValue('G1', 'Vehículo');
        $objPHPExcel->getActiveSheet()->setCellValue('H1', 'Fecha asignada');
        $objPHPExcel->getActiveSheet()->setCellValue('I1', 'Fecha y hora de entrega');
        $objPHPExcel->getActiveSheet()->setCellValue('J1', 'Costo inicial');
        $objPHPExcel->getActiveSheet()->setCellValue('K1', 'Costo extra');
        $objPHPExcel->getActiveSheet()->setCellValue('L1', 'Costo total');
        $objPHPExcel->getActiveSheet()->setCellValue('M1', 'Origen');
        $objPHPExcel->getActiveSheet()->setCellValue('N1', 'Notas');
        $objPHPExcel->getActiveSheet()->setCellValue('O1', 'Estado');

        foreach(range('A','O') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }
        $moneda = $this->get_info("moneda");
        $a=2; $b=2; $c=2; $d=2; $e=2; $f=2; $g=2; $h=2; $i=2; $j=2; $k=2; $l=2; $m=2; $n=2; $o=2;

        $query = $this->get_deliveries();
        setlocale(LC_TIME, "spanish");
        $rr = 1;
        foreach($query->result_array() as $row)
        {
            $venta = $this->db->get_where('sales', array('code'=>$row['sale_code']))->row_array();
            $cliente = $this->getName('client',$venta['client_id']).' '.$venta['nit'];
            $servicio = $this->db->get_where('service_transport', array('service_transport_id'=>$row['service_transport']))->row_array();
            $transport = '';
            if($servicio['transport_id']){
                $vehiculo = $this->db->get_where('transport', array('transport_id' => $servicio['transport_id']))->row_array();
                $transport = $vehiculo['name'].' - '.$vehiculo['license_plate'];
            }
            elseif($servicio['company_id']){
                $company = $this->db->get_where('delivery_company', array('delivery_company_id' => $servicio['company_id']))->row_array();
                $transport = $company['name'].' - '.$servicio['code'];
            }
            $fecha_asig = date("d-m-Y ", strtotime($row['fecha_asignada'])); $nueva_asig = strftime("%d de %B de %Y", strtotime($fecha_asig));
            $fecha_entr = date("d-m-Y h:i A", strtotime($row['fecha_entrega'])); $nueva_entr = strftime("%d de %B de %Y - %H:%M", strtotime($fecha_entr));
            $origen = ''; $metodo = $servicio['payment_method'];
            if($metodo == 0){ 
                $origen = '(Caja Chica) - Efectivo';
            } 
            else{
                $cuenta = $this->db->get_where('account_bank', array('account_bank_id' => $servicio['account_bank_id']))->row_array();
                $bank = $this->db->get_where('bank', array('bank_id' => $cuenta['bank_id']))->row()->name;
                $origen = '('.$bank.') - '.$cuenta['name_account'];
            }
            $estado = '';
            if ($row['status'] == 0) {
                $estado = 'Inactivo';
            }
            else{
                $estado = 'Activo';
            }

            $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $rr++);
            $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $row['code']);
            $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, $row['sale_code']);
            $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, $this->getName('admin',$row['responsable_id']));
            $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, $cliente);
            $objPHPExcel->getActiveSheet()->setCellValue('F'.$f++, $row['address']);
            $objPHPExcel->getActiveSheet()->setCellValue('G'.$g++, $transport);
            $objPHPExcel->getActiveSheet()->setCellValue('H'.$h++, $nueva_asig);
            $objPHPExcel->getActiveSheet()->setCellValue('I'.$i++, $fecha_entr);
            $objPHPExcel->getActiveSheet()->setCellValue('J'.$j++, $moneda.number_format($row['cost'],2,'.',','));
            $objPHPExcel->getActiveSheet()->setCellValue('K'.$k++, $moneda.number_format($row['cost_extra'],2,'.',','));
            $objPHPExcel->getActiveSheet()->setCellValue('L'.$l++, $moneda.number_format($row['total'],2,'.',','));
            $objPHPExcel->getActiveSheet()->setCellValue('M'.$m++, $origen);
            $objPHPExcel->getActiveSheet()->setCellValue('N'.$n++, $row['notes']);
            $objPHPExcel->getActiveSheet()->setCellValue('O'.$o++, $estado);
        }

        $objPHPExcel->getActiveSheet()->setTitle('Entregas Realizadas');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="Entregas_realizadas'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }

    public function downloadExcelCierreEntregas($date_initial = '', $date_final = '')
    {
        if ($date_initial == '' || $date_initial == '0') $date_initial = date('Y-m-d');
        if ($date_final == '' || $date_final == '0') $date_final = date('Y-m-d');
        $cierre = $this->get_cierre_entregas($date_initial, $date_final);
        $moneda = $this->get_info('moneda');
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $headers = array(
            'A'=>'Fecha','B'=>'Factura','C'=>'Código venta','D'=>'Tipo','E'=>'Cliente',
            'F'=>'Camión','G'=>'Piloto','H'=>'Productos','I'=>'Flete viaje','J'=>'Extra',
            'K'=>'Total viaje','L'=>'Flete venta','M'=>'Flete asignado venta','N'=>'Estado'
        );
        foreach ($headers as $col => $label) {
            $objPHPExcel->getActiveSheet()->setCellValue($col.'1', $label);
            $objPHPExcel->getActiveSheet()->getColumnDimension($col)->setAutoSize(true);
        }
        $r = 2;
        foreach ($cierre['rows'] as $row) {
            $objPHPExcel->getActiveSheet()->setCellValue('A'.$r, date('d/m/Y H:i', strtotime($row['fecha'])));
            $objPHPExcel->getActiveSheet()->setCellValue('B'.$r, $row['factura']);
            $objPHPExcel->getActiveSheet()->setCellValue('C'.$r, $row['sale_code']);
            $objPHPExcel->getActiveSheet()->setCellValue('D'.$r, $row['tipo_pago']);
            $objPHPExcel->getActiveSheet()->setCellValue('E'.$r, $row['cliente']);
            $objPHPExcel->getActiveSheet()->setCellValue('F'.$r, $row['camion']);
            $objPHPExcel->getActiveSheet()->setCellValue('G'.$r, $row['piloto']);
            $objPHPExcel->getActiveSheet()->setCellValue('H'.$r, $row['productos']);
            $objPHPExcel->getActiveSheet()->setCellValue('I'.$r, $moneda.number_format($row['flete_viaje'],2,'.',','));
            $objPHPExcel->getActiveSheet()->setCellValue('J'.$r, $moneda.number_format($row['costo_extra'],2,'.',','));
            $objPHPExcel->getActiveSheet()->setCellValue('K'.$r, $moneda.number_format($row['total_viaje'],2,'.',','));
            $objPHPExcel->getActiveSheet()->setCellValue('L'.$r, $moneda.number_format($row['flete_venta'],2,'.',','));
            $objPHPExcel->getActiveSheet()->setCellValue('M'.$r, $moneda.number_format($row['flete_asignado_venta'],2,'.',','));
            $objPHPExcel->getActiveSheet()->setCellValue('N'.$r, $row['estado_viaje']);
            $r++;
        }
        $r += 2;
        $objPHPExcel->getActiveSheet()->setCellValue('A'.$r, 'Acumulado por camión');
        $r++;
        $objPHPExcel->getActiveSheet()->setCellValue('A'.$r, 'Camión');
        $objPHPExcel->getActiveSheet()->setCellValue('B'.$r, 'Viajes');
        $objPHPExcel->getActiveSheet()->setCellValue('C'.$r, 'Flete');
        $objPHPExcel->getActiveSheet()->setCellValue('D'.$r, 'Extra');
        $objPHPExcel->getActiveSheet()->setCellValue('E'.$r, 'Total');
        $r++;
        foreach ($cierre['por_camion'] as $c) {
            $objPHPExcel->getActiveSheet()->setCellValue('A'.$r, $c['camion']);
            $objPHPExcel->getActiveSheet()->setCellValue('B'.$r, $c['viajes']);
            $objPHPExcel->getActiveSheet()->setCellValue('C'.$r, $moneda.number_format($c['flete'],2,'.',','));
            $objPHPExcel->getActiveSheet()->setCellValue('D'.$r, $moneda.number_format($c['extra'],2,'.',','));
            $objPHPExcel->getActiveSheet()->setCellValue('E'.$r, $moneda.number_format($c['total'],2,'.',','));
            $r++;
        }

        $objPHPExcel->getActiveSheet()->setTitle('Cierre entregas');
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="Cierre_entregas_'.$date_initial.'_'.$date_final.'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel);
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }

    public function downloadExcelCompras($initial, $final)
    {
        $total_tt = 0;
        $moneda = $this->get_info("moneda");
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', 'ID');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Código');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Fecha');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Proveedor');
        $objPHPExcel->getActiveSheet()->setCellValue('E1', 'Cantidad de Productos');
        $objPHPExcel->getActiveSheet()->setCellValue('F1', 'Total');
        $objPHPExcel->getActiveSheet()->setCellValue('G1', 'Estado');
        $objPHPExcel->getActiveSheet()->setCellValue('H1', 'Encargado');

        foreach(range('A','H') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a=2; $b=2; $c=2; $d=2; $e=2; $f=2; $g=2; $h=2;

        $query = $this->get_shopping_date($initial, $final);
        $rr = 1;
        foreach($query->result_array() as $row)
        {
            
            if($row['type']==1 ){
                $stado = 'Completado';
            }elseif($row['type']==2){
                $stado = 'Orden de compra';
            }elseif($row['type'] == 3){
                $stado = 'Solicitud de compra';
            }

            setlocale(LC_TIME, "spanish");
            $Nueva_Fecha = date("d-m-Y", strtotime( $row['datetime'] ));
            $provider = $this->db->get_where('provider', array('provider_id' => $row['provider']))->row()->name;
            $Mes_Anyo = strftime("%d de %B de %Y", strtotime($Nueva_Fecha)).' - '.date('h:i:s a', strtotime($row['datetime']));
            $total_format = $moneda.number_format($row['total'],2,'.',',');

            $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $rr++);
            $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $row['code']);
            $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, $Mes_Anyo);
            $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, $provider);
            $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, $row['num_products']);
            $objPHPExcel->getActiveSheet()->setCellValue('F'.$f++, $total_format);
            $objPHPExcel->getActiveSheet()->setCellValue('G'.$g++, $stado);
            $objPHPExcel->getActiveSheet()->setCellValue('H'.$h++, $this->getName('admin',$row['responsable']));
            $total_tt = $total_tt + $row['total'];
        }
        $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, 'Total:');
        $objPHPExcel->getActiveSheet()->setCellValue('F'.$f++, 'Q'.$total_tt);
        $objPHPExcel->getActiveSheet()->setTitle('Compras');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="Compras_'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }

    public function downloadExcelCreditos()
    {
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', 'ID');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Cliente');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Fecha');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'total');
        $objPHPExcel->getActiveSheet()->setCellValue('E1', 'Restante');
        $objPHPExcel->getActiveSheet()->setCellValue('F1', 'Estado');
        $objPHPExcel->getActiveSheet()->setCellValue('G1', 'Responsable');

        foreach(range('A','G') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a=2; $b=2; $c=2; $d=2; $e=2; $f=2; $g=2;  

        $branch_id = $this->session->userdata('branch_id');
        $query = $this->db->get_where('sales', array('status'=>1, 'credito'=>1, 'branch_id'=>$branch_id));

        $rr = 1;
        foreach($query->result_array() as $row)
        {
            
            if($row['estado']==1 ){
                $stado = 'Activo';
            }elseif($row['estado']==2){
                $stado = 'Completado';
            }elseif($row['estado'] == 3){
                $stado = 'Anulado';
            }
            $restante = $row['total']- $row['total_pagado'];
            setlocale(LC_TIME, "spanish");
            $Nueva_Fecha = date("d-m-Y", strtotime( $row['date'] ));				
            $Mes_Anyo = strftime("%d de %B de %Y", strtotime($Nueva_Fecha));

            $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $rr++);
            $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $row['name']);
            $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, $Mes_Anyo);
            $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, $moneda.number_format($row['total'],2,'.',','));
            $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, $moneda.number_format($restante,2,'.',','));
            $objPHPExcel->getActiveSheet()->setCellValue('F'.$f++, $stado);
            $objPHPExcel->getActiveSheet()->setCellValue('G'.$g++, $this->getName('admin',$row['responsable']));

        }

        $objPHPExcel->getActiveSheet()->setTitle('Creditos');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="Creditos_'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }

    public function downloadExcelAlertas()
    {
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', 'ID');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Productos');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Categoria');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Proveedores');
        $objPHPExcel->getActiveSheet()->setCellValue('E1', 'En tienda');
        $objPHPExcel->getActiveSheet()->setCellValue('F1', 'En bodega');
        $objPHPExcel->getActiveSheet()->setCellValue('G1', 'Precio');
        $objPHPExcel->getActiveSheet()->setCellValue('H1', 'Estado');

        foreach(range('A','H') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a=2; $b=2; $c=2; $d=2; $e=2; $f=2; $g=2; $h=2;  

        $branch_id = $this->session->userdata('branch_id');
        $query = $this->get_products( $branch_id );

        $rr = 1;
        foreach($query->result_array() as $row)
        {
            $category = $this->db->get_where('categories', array('category_id'=>$row['category']))->row()->name;
            $provider = $this->db->get_where('provider', array('provider_id'=>$row['provider']))->row()->name;
            $moneda = $this->crud_model->get_info("moneda");


            $stock_bodega = $this->get_stock($row['products_id'], 0);
            $stock_inventory = $this->get_stock($row['products_id'], $branch_id);
            if(($stock_inventory + $stock_bodega) <= $row['alert'] && ($stock_inventory + $stock_bodega) > 0){
                $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $rr++);
                $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $row['name']);
                $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, $category);
                $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, $provider);
                $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, $stock_inventory);
                $objPHPExcel->getActiveSheet()->setCellValue('F'.$f++, $stock_bodega);
                $objPHPExcel->getActiveSheet()->setCellValue('G'.$g++, $moneda.$row['price_sale']);
                $objPHPExcel->getActiveSheet()->setCellValue('H'.$h++, 'Alerta');
            }
        }

        $objPHPExcel->getActiveSheet()->setTitle('Alertas');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="Alertas_'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }

    public function downloadExcelIngresos()
    {
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', 'ID');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Fecha');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Monto');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Referencia');
        $objPHPExcel->getActiveSheet()->setCellValue('E1', 'Destino');

        foreach(range('A','E') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a=2; $b=2; $c=2; $d=2; $e=2;   

        $branch_id = $this->session->userdata('branch_id');
        $moneda = $this->crud_model->get_info("moneda");
        $query = $this->db->order_by('income_id','DESC')->get('income');

        $rr = 1;
        foreach($query->result_array() as $row)
        {
            setlocale(LC_TIME, "spanish");
            $Nueva_Fecha = date("d-m-Y", strtotime( $row['date'] ));				
            $Mes_Anyo = strftime("%d de %B de %Y", strtotime($Nueva_Fecha)); 
            if($row['origin'] == 0){
                $destino = 'Caja Chica';
            }else{
                $destino = $this->db->get_where('bank', array('bank_id' => $row['origin']))->row()->name;
            }

            $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $rr++);
            $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $Mes_Anyo);
            $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, $moneda.$row['amount']);
            $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, $row['sale_ref']);
            $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, $destino);
        }

        $objPHPExcel->getActiveSheet()->setTitle('Ingresos');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="Ingresos_'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }
    
    public function downloadExcelEgresos($status)
    {
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', 'ID');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Fecha');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Proveedor');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Destino');
        $objPHPExcel->getActiveSheet()->setCellValue('E1', 'Saldo inicial');
        $objPHPExcel->getActiveSheet()->setCellValue('F1', 'Débito');
        $objPHPExcel->getActiveSheet()->setCellValue('G1', 'Nuevo saldo');

        foreach(range('A','G') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a=2; $b=2; $c=2; $d=2; $e=2; $f=2; $g=2;

        $branch_id = $this->session->userdata('branch_id');
        $moneda = $this->crud_model->get_info("moneda");
        $query = $this->db->order_by('expense_id','DESC')->get_where('expense', array('status'=>$status));

        $rr = 1;
        foreach($query->result_array() as $row)
        {
            setlocale(LC_TIME, "spanish");
            $Nueva_Fecha = date("d-m-Y", strtotime( $row['date'] ));
            $Mes_Anyo = strftime("%d de %B de %Y", strtotime($Nueva_Fecha));
            if($row['origin'] == 0){
                $destino = '(Caja Chica) - Efectivo';
            }else{
                $account = $this->db->get_where('account_bank', array('account_bank_id' => $row['origin']))->row()->name_account;
                $bank_id = $this->db->get_where('account_bank', array('account_bank_id' => $row['origin']))->row()->bank_id;
                $bank = $this->db->get_where('bank', array('bank_id' => $bank_id))->row()->name;
                $destino = '('.$bank.') - '.$account;
            }

            $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $rr++);
            $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $Mes_Anyo);
            $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, $row['provider']);
            $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, $destino);
            $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, $moneda.number_format($row['saldo_inicial'],2,'.',','));
            $objPHPExcel->getActiveSheet()->setCellValue('F'.$f++, $moneda.number_format($row['amount'],2,'.',','));
            $objPHPExcel->getActiveSheet()->setCellValue('G'.$g++, $moneda.number_format($row['nuevo_saldo'],2,'.',','));
        }

        $objPHPExcel->getActiveSheet()->setTitle('Egresos');
    
        $state = '';
        if ($status == 1) {
            $state = 'activos';
        }
        else if ($status == 0) {
            $state = 'anulados';
        }

        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="Egresos_'.$state.'_'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }
    
    public function downloadExcelCashHistory($date_initial = '', $date_final = '')
    {
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', 'ID');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Responsable');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Fecha de corte');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Hora de Corte');
        $objPHPExcel->getActiveSheet()->setCellValue('E1', 'Monto inicial');
        $objPHPExcel->getActiveSheet()->setCellValue('F1', 'Monto final');
        $objPHPExcel->getActiveSheet()->setCellValue('G1', 'Diferencia');
        $objPHPExcel->getActiveSheet()->setCellValue('H1', 'Notas');
        
        foreach(range('A','H') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a = 2; $b =2; $c =2; $d =2; $e =2; $f =2; $g =2; $h=2;
        $moneda = $this->get_info("moneda");
        $branch_id = $this->session->userdata('branch_id');
        if ($date_initial == '' || $date_initial == '0') $date_initial = date('Y-m-d');
        if ($date_final == '' || $date_final == '0') $date_final = date('Y-m-d');
        $date_initial = date('Y-m-d', strtotime($date_initial));
        $date_final = date('Y-m-d', strtotime($date_final));

        $query = $this->db->query(
            "SELECT * FROM `cash_history`
             WHERE branch_id = ?
             AND DATE(date_close) >= DATE(?)
             AND DATE(date_close) <= DATE(?)
             ORDER BY date_close DESC, time_close DESC",
            array((int)$branch_id, $date_initial, $date_final)
        );
        foreach($query->result_array() as $row)
        {
            setlocale(LC_TIME, "spanish");
            $Nueva_Fecha = date("d-m-Y", strtotime($row['date_close']));
            $Mes_Anyo = strftime("%d de %B de %Y", strtotime($Nueva_Fecha));
            $Nueva_Hora = date("H:i:s", strtotime($row['time_close']));
            $Hora = strftime("%I:%M", strtotime($Nueva_Hora));

            $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $row['id']);
            $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $this->getName('admin', $row['user_id']));
            $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, $Mes_Anyo);
            $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, $Hora);
            $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, $moneda.number_format($row['amount_initial'],2,'.',','));
            $objPHPExcel->getActiveSheet()->setCellValue('F'.$f++, $moneda.number_format($row['amount_final'],2,'.',','));
            $objPHPExcel->getActiveSheet()->setCellValue('G'.$g++, $moneda.number_format($row['difference_cash'],2,'.',','));
            $objPHPExcel->getActiveSheet()->setCellValue('H'.$h++, $row['notes']);
        }
       
        $objPHPExcel->getActiveSheet()->setTitle('Cortes_de_caja');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="cortes_caja'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }
    
    public function downloadExcelVentaTraslado($initial, $final, $type = '')
    {
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', '#');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Código');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Producto');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Fecha');
        $objPHPExcel->getActiveSheet()->setCellValue('E1', 'Tipo');
        $objPHPExcel->getActiveSheet()->setCellValue('F1', 'Cantidad');
        $objPHPExcel->getActiveSheet()->setCellValue('G1', 'Precio');
        $objPHPExcel->getActiveSheet()->setCellValue('H1', 'Total');
        $objPHPExcel->getActiveSheet()->setCellValue('I1', 'Lote');
        $objPHPExcel->getActiveSheet()->setCellValue('J1', 'Factura');
        
        foreach(range('A','J') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a = 2; $b =2; $c =2; $d =2; $e =2; $f =2; $g =2; $h=2; $i =2; $j =2;
        $moneda = $this->get_info("moneda"); $cont = 1;
        $branch_id = $this->session->userdata('branch_id');

        $query = $this->getVentasTraslados($initial, $final, $type);
        foreach($query->result_array() as $row)
        {
            if($row['products_id_2'] > 0) $prod = $this->db->get_where("products", array("products_id"=>$row['products_id_2']))->row_array();
            else $prod = $this->db->get_where("products", array("products_id"=>$row['products_id']))->row_array();
            $amount = $row['amount']; $divisor = $row['amount'];
            $divisor = $row['amount'] + $this->db->query("SELECT SUM(amount) AS total FROM product_details WHERE status = 1 AND products_id = '".$row['products_id']."' AND activity_ref = '".$row['activity_ref']."' AND product_details_id != '".$row['product_details_id']."'")->row()->total;
            if ($row['products_id_2'] > 0 && $prod['cnt_prod_matriz'] > 0) {
                $amount = $row['amount'] / $prod['cnt_prod_matriz'];
                $divisor = $divisor / $prod['cnt_prod_matriz'];
            }
            $chk_factura = $this->db->get_where("shopping", array("code"=>$row['code']))->row()->chk_factura;
            $product = $prod['name']; if ($row['iva']) $product .= " (Afecto)"; else $product .= " (Exento)";
            $factura = ''; if($chk_factura == 1) $factura = "SI"; else $factura = "NO";
            $price = $row['price']; if ($divisor >= 1 && $row['description'] == 'Venta') $price = $row['price']/$divisor;
            $total = $row['price']; if ($row['description'] != 'Venta') $total = $row['price'] * $amount;
            if ($row['price'] == '') {
                $price = $moneda.number_format($row['cost'],2,'.',',');
                $total = $amount * $row['cost'];
            }
            
            $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $cont++);
            $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $prod['code']);
            $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, $product);
            $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, date("d/m/Y", strtotime($row['date'])));
            $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, $row['description'].' - '.$row['activity_ref']);
            $objPHPExcel->getActiveSheet()->setCellValue('F'.$f++, $amount);
            $objPHPExcel->getActiveSheet()->setCellValue('G'.$g++, $moneda.number_format($price,2,'.',','));
            $objPHPExcel->getActiveSheet()->setCellValue('H'.$h++, $moneda.number_format($total,2,'.',','));
            $objPHPExcel->getActiveSheet()->setCellValue('I'.$i++, $row['code']);
            $objPHPExcel->getActiveSheet()->setCellValue('J'.$j++, $factura);
        }
       
        $objPHPExcel->getActiveSheet()->setTitle('Movimientos_de_productos');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="movimiento_productos_'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }
    
  public function downloadExcelVentasProducto($initial, $final, $products_id = '')
{
    PHPExcel_Cell::setValueBinder(new PHPExcel_Cell_AdvancedValueBinder());
    
    $objPHPExcel = new PHPExcel();
    $objPHPExcel->setActiveSheetIndex(0);
    $objPHPExcel->getActiveSheet()->setCellValue('A1', '#');
    $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Producto');
    $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Venta');
    $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Fecha');
    $objPHPExcel->getActiveSheet()->setCellValue('E1', 'Cantidad');
    $objPHPExcel->getActiveSheet()->setCellValue('F1', 'Precio');
    $objPHPExcel->getActiveSheet()->setCellValue('G1', 'Total');
    
    foreach(range('A','G') as $columnID) {
        $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
    }

    $rowIndex = 2;
    $moneda = $this->get_info("moneda"); 
    $cont = 1;
    $branch_id = $this->session->userdata('branch_id');

    $query = $this->get_sales_product($initial, $final, $products_id);
    $gran_total = 0;

    foreach ($query->result_array() as $row) {
        if ($products_id != '') {
            // Manejo cuando se filtra por producto
            $prod = ($row['products_id_2'] > 0) 
                ? $this->db->get_where("products", array("products_id" => $row['products_id_2']))->row_array() 
                : $this->db->get_where("products", array("products_id" => $row['products_id']))->row_array();
            
            
            $productName .= $row['iva'] ? " (Afecto)" : " (Exento)";
            $amount = $row['amount'];
            if ($row['products_id_2'] > 0 && $prod['cnt_prod_matriz'] > 0) {
                $amount /= $prod['cnt_prod_matriz'];
            }
            $price = $moneda . number_format($row['price'], 2, '.', ',');
        } else {
            // Manejo cuando no se filtra por producto
            $prods = json_decode($row['products'], true);
            foreach ($prods as $pro) {
                $prod = $this->db->get_where("products", array("products_id" => $pro['product']))->row_array();
                $productName = $prod['code'] . ' ' . $prod['name'];
                $productName .= $pro['iva'] ? " (Afecto)" : " (Exento)";
                $amount = $pro['amount'];
                $price = $moneda . number_format($pro['price'], 2, '.', ',');
                
                $objPHPExcel->getActiveSheet()->setCellValue('A' . $rowIndex, $cont++);
                $objPHPExcel->getActiveSheet()->setCellValue('B' . $rowIndex, $prod['code']);
                $objPHPExcel->getActiveSheet()->setCellValue('C' . $rowIndex, $prod['name']);
                $objPHPExcel->getActiveSheet()->setCellValue('D' . $rowIndex, $row['code']);
                $objPHPExcel->getActiveSheet()->setCellValue('E' . $rowIndex, date("d/m/Y", strtotime($row['date'])));
                $objPHPExcel->getActiveSheet()->setCellValue('F' . $rowIndex, $amount);
                $objPHPExcel->getActiveSheet()->setCellValue('G' . $rowIndex, $price);
                $objPHPExcel->getActiveSheet()->setCellValue('H' . $rowIndex, $moneda . number_format($pro['amount'] * $pro['price'], 2, '.', ','));
                $gran_total += $pro['amount'] * $pro['price'];
                $rowIndex++;
            }
            continue;
        }

        $objPHPExcel->getActiveSheet()->setCellValue('A' . $rowIndex, $cont++);
        $objPHPExcel->getActiveSheet()->setCellValue('B' . $rowIndex, $prod['code']);
        $objPHPExcel->getActiveSheet()->setCellValue('C' . $rowIndex, $prod['name']);
        $objPHPExcel->getActiveSheet()->setCellValue('D' . $rowIndex, $row['code']);
        $objPHPExcel->getActiveSheet()->setCellValue('E' . $rowIndex, date("d/m/Y", strtotime($row['date'])));
        $objPHPExcel->getActiveSheet()->setCellValue('F' . $rowIndex, $amount);
        $objPHPExcel->getActiveSheet()->setCellValue('G' . $rowIndex, $price);
        $objPHPExcel->getActiveSheet()->setCellValue('H' . $rowIndex, $moneda . number_format($row['total'], 2, '.', ','));
        $gran_total += $row['total'];
        $rowIndex++;
    }

    $objPHPExcel->getActiveSheet()->setCellValue('F' . $rowIndex, 'Total');
    $objPHPExcel->getActiveSheet()->setCellValue('G' . $rowIndex, $moneda . number_format($gran_total, 2, '.', ','));
    
    $objPHPExcel->getActiveSheet()->setTitle('Ventas_por_producto');

    header("Content-Type: application/vnd.ms-excel");
    header('Content-Disposition: attachment;filename="ventas_por_producto_' . date('d-m-y_h:i:s') . '.xlsx"');
    header("Cache-Control: max-age=0");
    $objWriter = PHPExcel_IOFactory::createWriter($objPHPExcel, 'Excel2007');
    $objWriter->save('php://output');
}

    
    public function downloadExcelVentasMarca($initial, $final, $mark_id = '')
    {
        log_message("error", "Excel Ventas por marca");
        PHPExcel_Cell::setValueBinder(new PHPExcel_Cell_AdvancedValueBinder());
        log_message("error", "Mark ID: $mark_id");
        
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', '#');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Fecha');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Marca');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Código Producto');
        $objPHPExcel->getActiveSheet()->setCellValue('E1', 'Nombre Producto');
        $objPHPExcel->getActiveSheet()->setCellValue('F1', 'Venta');
        $objPHPExcel->getActiveSheet()->setCellValue('G1', 'Cliente');
        $objPHPExcel->getActiveSheet()->setCellValue('H1', 'Cantidad');
        $objPHPExcel->getActiveSheet()->setCellValue('I1', 'Precio');
        $objPHPExcel->getActiveSheet()->setCellValue('J1', 'Total');
        
        foreach(range('A','J') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }
    
        $a = 2; $b =2; $c =2; $d =2; $e =2; $f =2; $g =2; $h =2; $i =2; $j =2;
        $moneda = $this->get_info("moneda"); $cont = 1;
        $branch_id = $this->session->userdata('branch_id');
    
        $query = $this->get_sales_mark($initial, $final, $mark_id);
        foreach($query->result_array() as $row)
        {
            $mark = ''; $product_code = ''; $product_name = ''; $amount = ''; $price = ''; $client = "Consumidor Final"; 
            $total = $moneda.number_format($row['total'],2,'.',',');
            
            if($row['client_id']) {
                $client = $this->crud_model->getName("client", $row['client_id']);
            }
            
            if ($mark_id != '') {
                $prod = $this->db->get_where("products", array("products_id"=>$row['products_id']))->row_array();
                $mark = $this->db->get_where('mark', array('mark_id'=>$row['mark']))->row()->name;
                $product_code = $prod['code'];
                $product_name = $prod['name'];
                if ($row['iva']) $product_name .= " (Afecto)";
                else $product_name .= " (Exento)";
                $amount = $row['amount'];
                $price = $moneda.number_format($row['price'],2,'.',',');
            } else {
                $prods = json_decode($row['products'], true); 
                $i = 1; 
                $count = count($prods);
                foreach($prods as $pro){
                    $prod = $this->db->get_where("products", array("products_id"=>$pro['product']))->row_array();
                    $ma = $this->db->get_where("mark", array("mark_id"=>$prod['mark']))->row_array();
                    $mark .= $ma['name'].'.';
                    $product_code .= $prod['code'];
                    $product_name .= $prod['name'];
                    if ($pro['iva']) $product_name .= " (Afecto)";
                    else $product_name .= " (Exento)";
                    $amount .= $pro['amount'];
                    if ($i < $count) {
                        $mark .= ''.PHP_EOL.'';
                        $product_code .= ''.PHP_EOL.'';
                        $product_name .= ''.PHP_EOL.'';
                        $amount .= ''.PHP_EOL.'';
                    }
                    $i++;
                }
            }
            
            $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $cont++);
            $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, date("d/m/Y", strtotime($row['date'])));
            $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, $mark);
            $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, $product_code);
            $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, $product_name);
            $objPHPExcel->getActiveSheet()->setCellValue('F'.$f++, $row['code']);
            $objPHPExcel->getActiveSheet()->setCellValue('G'.$g++, $client);
            $objPHPExcel->getActiveSheet()->setCellValue('H'.$h++, $amount);
            $objPHPExcel->getActiveSheet()->setCellValue('I'.$i++, $price);
            $objPHPExcel->getActiveSheet()->setCellValue('J'.$j++, $total);
        }
        
        $objPHPExcel->getActiveSheet()->setTitle('Ventas_por_marca');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="ventas_por_marca_'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }

    
    public function downloadExcelVentasAfectas($initial, $final)
    {
        PHPExcel_Cell::setValueBinder(new PHPExcel_Cell_AdvancedValueBinder());
    
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $sheet = $objPHPExcel->getActiveSheet();
    
        // Encabezados
        $headers = ['#', 'Fecha', 'Código', 'Cliente', 'Codigo', 'Producto', 'Cantidad', 'Precio', 'Total'];
        $columnLetters = range('A', 'I');
    
        foreach ($headers as $index => $header) {
            $sheet->setCellValue($columnLetters[$index] . '1', $header);
        }
    
        foreach (range('A', 'H') as $columnID) {
            $sheet->getColumnDimension($columnID)->setAutoSize(true);
        }
    
        $rowNumber = 2; // Empezamos desde la segunda fila
        $moneda = $this->get_info("moneda");
        $cont = 1;
    
        $query = $this->get_sales_affects($initial, $final);
    
        foreach ($query->result_array() as $row) {
            $client = "Consumidor Final";
            if ($row['client_id']) {
                $client = $this->getName("client", $row['client_id']);
            }
    
            $prods = json_decode($row['products'], true);
    
            foreach ($prods as $pro) {
                if ($pro['iva']) {
                    $prod = $this->db->get_where("products", array("products_id" => $pro['product']))->row_array();
                    $product = $prod['name'] . " (Afecto)";
    
                    if ($row['my'] == '1') {
                        $price = $pro['price_my'];
                    } elseif ($row['my'] == '2') {
                        $price = $pro['price'];
                    } elseif ($row['my'] == '3') {
                        $price = $pro['price_farma'];
                    }
    
                    $total = $pro['amount'] * $price;
    
                    // Escribimos en la fila actual
                    $sheet->setCellValue('A' . $rowNumber, $cont);
                    $sheet->setCellValue('B' . $rowNumber, date("d/m/Y", strtotime($row['date'])));
                    $sheet->setCellValue('C' . $rowNumber, $row['code']);
                    $sheet->setCellValue('D' . $rowNumber, $client);
                    $sheet->setCellValue('E' . $rowNumber, $prod['code']);
                    $sheet->setCellValue('F' . $rowNumber, $product);
                    $sheet->setCellValue('G' . $rowNumber, $pro['amount']);
                    $sheet->setCellValue('H' . $rowNumber, $price);
                    $sheet->setCellValue('I' . $rowNumber, $moneda . number_format($total, 2, '.', ','));
    
                    $rowNumber++; // Aumentamos la fila para el siguiente producto
                }
            }
    
            $cont++; // Incrementamos el número de venta
        }
    
        $sheet->setTitle('Ventas_afectas');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet");
        header('Content-Disposition: attachment;filename="ventas_afectas_' . date('d-m-y_h-i-s') . '.xlsx"');
        header("Content-Transfer-Encoding: binary");
    
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel);
        $objWriter->save('php://output');
    }

    
   public function downloadExcelVentasExentas($initial, $final)
    {
        PHPExcel_Cell::setValueBinder(new PHPExcel_Cell_AdvancedValueBinder());
    
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $sheet = $objPHPExcel->getActiveSheet();
    
        // Encabezados
        $headers = ['#', 'Fecha', 'Código', 'Cliente', 'Codigo', 'Producto', 'Cantidad', 'Precio', 'Total'];
        $columnLetters = range('A', 'I');
    
        foreach ($headers as $index => $header) {
            $sheet->setCellValue($columnLetters[$index] . '1', $header);
        }
    
        foreach (range('A', 'H') as $columnID) {
            $sheet->getColumnDimension($columnID)->setAutoSize(true);
        }
    
        $rowNumber = 2; // Empezamos desde la segunda fila
        $moneda = $this->get_info("moneda");
        $cont = 1;
    
        $query = $this->get_sales_exents($initial, $final);
    
        foreach ($query->result_array() as $row) {
            $client = "Consumidor Final";
            if ($row['client_id']) {
                $client = $this->getName("client", $row['client_id']);
            }
    
            $prods = json_decode($row['products'], true);
    
            foreach ($prods as $pro) {
                if (!$pro['iva']) { // Solo productos exentos
                    $prod = $this->db->get_where("products", array("products_id" => $pro['product']))->row_array();
                    $product = $prod['name'] . " (Exento)";
    
                    if ($row['my'] == '1') {
                        $price = $pro['price_my'];
                    } elseif ($row['my'] == '2') {
                        $price = $pro['price'];
                    } elseif ($row['my'] == '3') {
                        $price = $pro['price_farma'];
                    }
    
                    $total = $pro['amount'] * $price;
    
                    // Escribimos en la fila actual
                    $sheet->setCellValue('A' . $rowNumber, $cont);
                    $sheet->setCellValue('B' . $rowNumber, date("d/m/Y", strtotime($row['date'])));
                    $sheet->setCellValue('C' . $rowNumber, $row['code']);
                    $sheet->setCellValue('D' . $rowNumber, $client);
                    $sheet->setCellValue('E' . $rowNumber, $prod['code']);
                    $sheet->setCellValue('F' . $rowNumber, $product);
                    $sheet->setCellValue('G' . $rowNumber, $pro['amount']);
                    $sheet->setCellValue('H' . $rowNumber, $price);
                    $sheet->setCellValue('I' . $rowNumber, $moneda . number_format($total, 2, '.', ','));
    
                    $rowNumber++; // Aumentamos la fila para el siguiente producto
                }
            }
    
            $cont++; // Incrementamos el número de venta
        }
    
        $sheet->setTitle('Ventas_Exentas');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet");
        header('Content-Disposition: attachment;filename="ventas_exentas_' . date('d-m-y_h-i-s') . '.xlsx"');
        header("Content-Transfer-Encoding: binary");
    
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel);
        $objWriter->save('php://output');
    }

    
    public function downloadExcelCuentasCobrar($initial, $final, $client_id = '')
    {
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', '#');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Venta');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Cliente NIT');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Cliente');
        $objPHPExcel->getActiveSheet()->setCellValue('E1', 'Fecha');
        $objPHPExcel->getActiveSheet()->setCellValue('F1', 'Productos');
        $objPHPExcel->getActiveSheet()->setCellValue('G1', 'Pendiente');
        $objPHPExcel->getActiveSheet()->setCellValue('H1', 'Total');
        
        foreach(range('A','G') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a = 2; $b =2; $c =2; $d =2; $e =2; $f =2; $g =2; $h =2;
        $moneda = $this->get_info("moneda"); $cont = 1;
        $branch_id = $this->session->userdata('branch_id');

        $query = $this->get_accounts_receivable($initial, $final, $client_id);
        foreach($query->result_array() as $row)
        {
            $product = ''; $amount = ''; $price = ''; $total = ''; $cliente = "Consumidor Final"; $pendiente = $row['total']; $actions = '';
            
            if ($row['client_id'] > 0) {
                $cli = $this->db->get_where('client', array('client_id'=>$row['client_id']))->row_array();
                $cliente = trim($cli['name']).' '.trim($cli['last_name']);
            } 
            // log_message("error", "Product: ".$row->products);
            $prods = json_decode($row['products'], true); $i = 1;
            $count = count($prods);
            foreach($prods as $pro){
                // log_message("error", "Product: ".$pro['product']);
                $prod = $this->db->get_where("products", array("products_id"=>$pro['product']))->row_array();
                
                $product .= $prod['code'].' '.$prod['name'];
                if ($pro['iva']) $product .= " (Afecto)";
                else $product .= " (Exento)";
                
                if ($i<$count) $product .= " <br>";
                $i++;
            }
            $pagos = $this->db->query("SELECT SUM(IFNULL(amount,0)) AS total FROM credit_details WHERE sales_id = '".$row['sales_id']."' AND status = 1")->row()->total;
            if ($pagos > 0) $pendiente -= $pagos;
            
            $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $cont++);
            $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $row['code']);
            $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, $cli['nit']);
            $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, $cliente);
            $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, date("d/m/Y", strtotime($row['date'])));
            $objPHPExcel->getActiveSheet()->setCellValue('F'.$f++, $product);
            $objPHPExcel->getActiveSheet()->setCellValue('G'.$g++, $moneda.number_format($pendiente,2,'.',','));
            $objPHPExcel->getActiveSheet()->setCellValue('H'.$h++, $moneda.number_format($row['total'],2,'.',','));
        }
       
        $objPHPExcel->getActiveSheet()->setTitle('Cuentas por cobrar');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="cuentas_por_cobrar_'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }
    
    public function downloadExcelCuentasPagar($initial, $final, $client_id = '')
    {
        PHPExcel_Cell::setValueBinder(new PHPExcel_Cell_AdvancedValueBinder());
        
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', '#');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Compra');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Proveedor');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Fecha');
        $objPHPExcel->getActiveSheet()->setCellValue('E1', 'Pendiente');
        $objPHPExcel->getActiveSheet()->setCellValue('F1', 'Total');
        
        foreach(range('A','G') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a = 2; $b =2; $c =2; $d =2; $e =2; $f =2; $g =2;
        $moneda = $this->get_info("moneda"); $cont = 1;
        $branch_id = $this->session->userdata('branch_id');

        $query = $this->get_accounts_payable($initial, $final, $client_id);
        foreach($query->result_array() as $row)
        {
            $product = ''; $amount = ''; $price = ''; $total = ''; $provider = ''; $pendiente = $row['total']; $actions = '';
            
            $prov = $this->db->get_where('provider', array('provider_id'=>$row['provider']))->row_array();
            if($row['provider']) $provider = trim($prov['nit']).' - ';
            $provider .= trim($prov['name']);
            // log_message("error", "Product: ".$row->products);
            $prods = json_decode($row['products'], true); $i = 1;
            $count = count($prods);
            foreach($prods as $pro){
                // log_message("error", "Product: ".$pro['product']);
                $prod = $this->db->get_where("products", array("products_id"=>$pro['product']))->row_array();
                
                $product .= $prod['code'].' '.$prod['name'];
                if ($pro['iva']) $product .= " (Afecto)";
                else $product .= " (Exento)";
                
                if ($i<$count) $product .= ''.PHP_EOL.'';
                $i++;
            }
            $pagos = $this->db->query("SELECT SUM(IFNULL(amount,0)) AS total FROM credit_details WHERE sales_id = '".$row['shopping_id']."' AND status = 1")->row()->total;
            if ($pagos > 0) $pendiente -= $pagos;
            
            $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $cont++);
            $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $row['code']);
            $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, $provider);
            $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, date("d/m/Y", strtotime($row['date'])));
            $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, $moneda.number_format($pendiente,2,'.',','));
            $objPHPExcel->getActiveSheet()->setCellValue('F'.$f++, $moneda.number_format($row['total'],2,'.',','));
        }
       
        $objPHPExcel->getActiveSheet()->setTitle('Cuentas por pagar');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="cuentas_por_pagar_'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }
    
    public function downloadExcelVentasVendedor($initial, $final, $vendedor_id = '')
    {
        PHPExcel_Cell::setValueBinder(new PHPExcel_Cell_AdvancedValueBinder());
        
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', '#');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Vendedor');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Venta');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Cliente');
        $objPHPExcel->getActiveSheet()->setCellValue('E1', 'Fecha');
        $objPHPExcel->getActiveSheet()->setCellValue('F1', 'Cantidad');
        $objPHPExcel->getActiveSheet()->setCellValue('G1', 'Total');
        
        foreach(range('A','G') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a = 2; $b =2; $c =2; $d =2; $e =2; $f =2; $g =2;
        $moneda = $this->get_info("moneda"); $cont = 1;
        $branch_id = $this->session->userdata('branch_id');

        $query = $this->get_sales_seller($initial, $final, $vendedor_id);
        foreach($query->result_array() as $row)
        {
            $client = "Consumidor Final"; $vendedor = '';
            
            if($row['client_id']) {
                $client = $this->crud_model->getName("client", $row['client_id']);
            }
            /*if ($row['user_sale']) {
                $vendedor = $this->crud_model->getName("admin", $row['user_sale']);
            } else {*/
                $vendedor = $this->crud_model->getName("admin", $row['responsable']);
            //}
            
            $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $cont++);
            $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $vendedor);
            $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, $row['code']);
            $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, $client);
            $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, date("d/m/Y", strtotime($row['date'])));
            $objPHPExcel->getActiveSheet()->setCellValue('F'.$f++, $row['num_products']);
            $objPHPExcel->getActiveSheet()->setCellValue('G'.$g++, $moneda.number_format($row['total'],2,'.',','));
        }
       
        $objPHPExcel->getActiveSheet()->setTitle('Ventas por vendedor');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="ventas_por_vendedor_'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }
     
    public function downloadExcelPerdidaDetallesFechas($initial, $final)
    {
        PHPExcel_Cell::setValueBinder(new PHPExcel_Cell_AdvancedValueBinder());
        
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', '#');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Transacción');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Fecha');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Código');
        $objPHPExcel->getActiveSheet()->setCellValue('E1', 'Producto');
        $objPHPExcel->getActiveSheet()->setCellValue('F1', 'Unidades');
        $objPHPExcel->getActiveSheet()->setCellValue('G1', 'Costo');
        $objPHPExcel->getActiveSheet()->setCellValue('H1', 'Total');
        
        foreach(range('A','G') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a = 2; $b =2; $c =2; $d =2; $e =2; $f =2; $g =2;$h =2;
        $moneda = $this->get_info("moneda"); $cont = 1; $total = 0;
        $branch_id = $this->session->userdata('branch_id');

        $query = $this->get_losses_products($initial, $final);
        foreach($query->result_array() as $data)
        {
            $rows = json_decode($data['lotes'], true); $sub = 0;
            foreach($rows as $row){
                $sub = 0;
                if ($row['amount'] > 0) {
                    $prod = $this->db->get_where('products', array('products_id'=>$row['product']))->row_array();
				    $sub = $row['amount']*$row['price'];
                    $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $cont++);
                    $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $data['code']);
                    $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, date("d/m/Y", strtotime($data['datetime'])));
                    $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, $prod['code']);
                    $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, $prod['name']);
                    $objPHPExcel->getActiveSheet()->setCellValue('F'.$f++, $row['amount']);
                    $objPHPExcel->getActiveSheet()->setCellValue('G'.$g++, $moneda.$row['price']);
                    $objPHPExcel->getActiveSheet()->setCellValue('H'.$h++, $moneda.number_format($sub,2,'.',','));
                    $total += $sub;
                }
            }
        }
        
        $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, '');
        $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, '');
        $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, '');
        $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, '');
        $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, '');
        $objPHPExcel->getActiveSheet()->setCellValue('F'.$f++, '');
        $objPHPExcel->getActiveSheet()->setCellValue('G'.$g++, "Total");
        $objPHPExcel->getActiveSheet()->setCellValue('H'.$h++, $moneda.number_format($total,0,'',''));
       
        $objPHPExcel->getActiveSheet()->setTitle('Productos en pérdida');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="productos_en_pérdida_'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }
    
    public function downloadExcelProductosVencidos($initial, $final)
    {
        PHPExcel_Cell::setValueBinder(new PHPExcel_Cell_AdvancedValueBinder());
        
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', '#');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Lote');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Código');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Producto');
        $objPHPExcel->getActiveSheet()->setCellValue('E1', 'Fecha de compra');
        $objPHPExcel->getActiveSheet()->setCellValue('F1', 'Vencimiento');
        $objPHPExcel->getActiveSheet()->setCellValue('G1', 'Unidades compradas');
        $objPHPExcel->getActiveSheet()->setCellValue('H1', 'Unidades vencidas');
        $objPHPExcel->getActiveSheet()->setCellValue('I1', 'Precio de compra');
        $objPHPExcel->getActiveSheet()->setCellValue('J1', 'Total en pérdida');
        
        foreach(range('A','J') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a = 2; $b =2; $c =2; $d =2; $e =2; $f =2; $g =2; $h =2; $i =2; $j =2;
        $moneda = $this->get_info("moneda"); $cont = 1; $total = 0; $sub = 0;
        $branch_id = $this->session->userdata('branch_id');

        $query = $this->get_expired_products_dates($initial, $final);
        foreach($query->result_array() as $row)
        {
            $sub = $row['existencia'] * $row['precio'];
            $prod = $this->db->get_where('products', array('products_id'=>$row['id_producto']))->row_array();
            $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $cont++);
            $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $row['code']);
            $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, $prod['code']);
            $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, $prod['name']);
            $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, date("d/m/Y", strtotime($row['fecha'])));
            $objPHPExcel->getActiveSheet()->setCellValue('F'.$f++, date("d/m/Y", strtotime($row['fecha_vencimiento'])));
            $objPHPExcel->getActiveSheet()->setCellValue('G'.$g++, number_format($row['cantidad'],0,'',''));
            $objPHPExcel->getActiveSheet()->setCellValue('H'.$h++, number_format($row['existencia'],0,'',''));
            $objPHPExcel->getActiveSheet()->setCellValue('I'.$i++, $moneda.number_format($row['precio'],0,'',''));
            $objPHPExcel->getActiveSheet()->setCellValue('J'.$j++, $moneda.number_format($sub,0,'',''));
            $total += $sub;
        }
        
        $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, '');
        $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, '');
        $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, '');
        $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, '');
        $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, '');
        $objPHPExcel->getActiveSheet()->setCellValue('F'.$f++, '');
        $objPHPExcel->getActiveSheet()->setCellValue('G'.$g++, '');
        $objPHPExcel->getActiveSheet()->setCellValue('H'.$h++, '');
        $objPHPExcel->getActiveSheet()->setCellValue('I'.$i++, "Total");
        $objPHPExcel->getActiveSheet()->setCellValue('J'.$j++, $moneda.number_format($total,0,'',''));
       
        $objPHPExcel->getActiveSheet()->setTitle('Productos vencidos');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="productos_vencidos_'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }
    
    public function downloadExcelincreases_details($initial, $final)
    {
        PHPExcel_Cell::setValueBinder(new PHPExcel_Cell_AdvancedValueBinder());
        
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', '#');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Codigo');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Producto');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Fecha');
        $objPHPExcel->getActiveSheet()->setCellValue('E1', 'Responsable');
        $objPHPExcel->getActiveSheet()->setCellValue('F1', 'Unidades');
        $objPHPExcel->getActiveSheet()->setCellValue('G1', 'Costo');
        $objPHPExcel->getActiveSheet()->setCellValue('H1', 'Total');
        
        foreach(range('A','J') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a = 2; $b =2; $c =2; $d =2; $e =2; $f =2; $g =2; $h =2; $i =2; $j =2;
        $moneda = $this->get_info("moneda"); $cont = 1; $total = 0; $sub = 0;
        $branch_id = $this->session->userdata('branch_id');
        $datoss = $this->crud_model->get_increases_details($initial,$final); 
        foreach($datoss->result_array() as $rows)
        {
            $products_id = $rows['products_id'];
            if ($rows['products_id_2']) {
            $products_id = $rows['products_id_2'];
            }
            $prod = $this->db->get_where('products', array('products_id'=>$products_id))->row();
            $sub = $rows['amount'] * $rows['cost'];
            $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $cont++);
            $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $rows['code']);
            $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, $prod->code.' '.$prod->name);
            $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, date("d/m/Y h:i a", strtotime($rows['datetime'])));
            $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, $this->crud_model->getName("admin", $rows['responsable']));
            $objPHPExcel->getActiveSheet()->setCellValue('F'.$f++, number_format($rows['amount'],2,'.',','));
            $objPHPExcel->getActiveSheet()->setCellValue('G'.$g++, number_format($rows['cost'],2,'.',','));
            $objPHPExcel->getActiveSheet()->setCellValue('H'.$h++, number_format($sub,2,'.',','));
            $total += $sub;
        }
        
        $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, '');
        $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, '');
        $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, '');
        $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, '');
        $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, '');
        $objPHPExcel->getActiveSheet()->setCellValue('F'.$f++, '');
        $objPHPExcel->getActiveSheet()->setCellValue('G'.$g++, "Total");
        $objPHPExcel->getActiveSheet()->setCellValue('H'.$h++, $moneda.number_format($total,2,'.',','));
        
       
        $objPHPExcel->getActiveSheet()->setTitle('Productos vencidos');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="Ingreso_productos_'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }
    
    /* .pdf */
    public function downloadPDFCategories()
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'status' => '1'
        );
        $html = $this->load->view('backend/viewspdf/categories.php',$data,TRUE); 
        $pdfFilePath = "reporte_categorias-".date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }
    
    public function downloadPDFTypesProduct()
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'status' => '1'
        );
        $html = $this->load->view('backend/viewspdf/types_product.php',$data,TRUE); 
        $pdfFilePath = "reporte_tipos_productos-".date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }

    public function downloadPDFMarks()
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'status' => '1'
        );
        $html = $this->load->view('backend/viewspdf/marks.php',$data,TRUE); 
        $pdfFilePath = "reporte_marcas-".date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }
    
    public function downloadPDFAccountBanks()
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'status' => '1'
        );
        $html = $this->load->view('backend/viewspdf/account_banks.php',$data,TRUE); 
        $pdfFilePath = "reporte_cuentas_bancarias-".date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }
    
    public function downloadPDFTransports()
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'status' => '1'
        );
        $html = $this->load->view('backend/viewspdf/transports.php',$data,TRUE); 
        $pdfFilePath = "reporte_transportes-".date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }
    
    public function downloadPDFTransportServices()
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'status' => '1'
        );
        $html = $this->load->view('backend/viewspdf/transportservices.php',$data,TRUE); 
        $pdfFilePath = "reporte_servicio_transportes-".date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }

    public function downloadPDFTransfers()
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'status' => '1'
        );
        $html = $this->load->view('backend/viewspdf/transfers.php',$data,TRUE); 
        $pdfFilePath = "reporte_traslados-".date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }

    public function downloadPDFProveedores()
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'status' => '1'
        );
        $html = $this->load->view('backend/viewspdf/proveedores.php',$data,TRUE); 
        $pdfFilePath = "reporte_de_proveedores-".date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }

    public function downloadPDFClientes()
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'status' => '1'
        );
        $html = $this->load->view('backend/viewspdf/clientes.php',$data,TRUE); 
        $pdfFilePath = "reporte_de_clientes-".date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }
    public function downloadPDFActividades($ID,$date)
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'status' => '1',
        'ID' => $ID,
        'date' => $date,
        );
        $html = $this->load->view('backend/viewspdf/actividades.php',$data,TRUE); 
        $pdfFilePath = "reporte_de_actividades-".date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }

    public function downloadPDFEmpleados()
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'status' => '1',
        );
        $html = $this->load->view('backend/viewspdf/empleados.php',$data,TRUE); 
        $pdfFilePath = "reporte_de_empleados-".date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }

    public function downloadPDFEmpleado($ID)
    {
        $employee = $this->db->get_where('admin', array('admin_id' => $ID, 'type' => 2))->row_array();
        if (!$employee) {
            show_404();
            return;
        }

        $data = array(
            'employee' => $employee,
        );
        $html = $this->load->view('backend/viewspdf/empleado.php', $data, TRUE);
        $pdfFilePath = "perfil_empleado-".$ID."-".date('Ymd_His').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8', 'A4');
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html, 2);
        $mpdf->Output($pdfFilePath, "I");
    }

    public function downloadPDFRoles()
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'status' => '1',
        );
        $html = $this->load->view('backend/viewspdf/roles.php',$data,TRUE); 
        $pdfFilePath = "reporte_de_roles-".date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }

    public function downloadPDFRol($ID)
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'ID' => $ID,
        );
        $html = $this->load->view('backend/viewspdf/rol.php',$data,TRUE); 
        $pdfFilePath = "reporte_de_rol-".$ID.'-'.date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }

    public function imprimir_payroll($ID, $post)
    {
        $data = array(
            'status' => '1',
            'ID' => $ID,
            'post' => $post,
        );
        $payroll_name = $this->db->get_where('payroll', array('payroll_id' => $ID))->row()->payroll_name;
        if (empty($payroll_name)) {
            $payroll_name = 'Oficial';
        }

        $is_bonus = in_array($payroll_name, array('Bono 14', 'Aguinaldo'), true);
        $employee_id = (int) $post;
        // Resumen del pago (planilla/bono) con /0; boleta solo por empleado.
        $use_boleta = ($employee_id > 0);

        if ($use_boleta) {
            $html = $this->load->view('backend/viewspdf/payroll_boleta.php', $data, TRUE);
            $pdf_label = $is_bonus
                ? 'Boleta_'.str_replace(' ', '_', $payroll_name)
                : 'Boleta_planilla_'.strtolower($payroll_name);
        } else {
            $html = $this->load->view('backend/viewspdf/payroll.php', $data, TRUE);
            $pdf_label = in_array($payroll_name, array('Oficial', 'Interna'), true)
                ? 'Planilla_'.strtolower($payroll_name)
                : str_replace(' ', '_', $payroll_name);
        }

        $pdfFilePath = $pdf_label."-".date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4');
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html, 2);
        $mpdf->Output($pdfFilePath, "I");
    }

    public function imprimir_vacation($ID)
    {
        $data = array(
            'ID' => (int) $ID,
        );
        $html = $this->load->view('backend/viewspdf/vacation.php', $data, TRUE);
        $pdfFilePath = 'Comprobante_vacaciones-'.$ID.'-'.date('d/m/Y H:i:s').'.pdf';
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8', 'A4');
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html, 2);
        $mpdf->Output($pdfFilePath, 'I');
    }
    
    public function downloadPDFplanilla()
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'status' => '1'
        );
        $html = $this->load->view('backend/viewspdf/planilla.php',$data,TRUE); 
        $pdfFilePath = "Reporte_de_planillas-".date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }

    public function downloadPDFBodega()
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'status' => '1'
        );
        $html = $this->load->view('backend/viewspdf/bodega.php',$data,TRUE); 
        $pdfFilePath = "Reporte_de_bodega-".date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }

    public function downloadPDFInventario()
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'status' => '1'
        );
        $html = $this->load->view('backend/viewspdf/inventario.php',$data,TRUE); 
        $pdfFilePath = "Reporte_de_inventario-".date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }

    public function downloadPDFCotizaciones()
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'status' => '1'
        );
        $html = $this->load->view('backend/viewspdf/cotizaciones.php',$data,TRUE); 
        $pdfFilePath = "Reporte_de_cotizaciones-".date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }

    public function downloadPDFQuotes($ID)
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'status' => '1',
        'ID' =>$ID
        );
        //$html = $this->load->view('backend/viewspdf/reciboCotizacion.php',$data,TRUE); 
        $html = $this->load->view('backend/viewspdf/quotes.php',$data,TRUE); 
        $pdfFilePath = "Cotización-".date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }

    public function downloadPDFVentas($initial, $final)
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
            'status' => '1',
            'initial' => $initial,
            'final' => $final
        );
        $html = $this->load->view('backend/viewspdf/ventas.php',$data,TRUE); 
        $pdfFilePath = "Ventas-".date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }

    public function downloadPDFVenta($code)
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'status' => '1',
        'code' => $code
        );
        $html = $this->load->view('backend/viewspdf/venta.php',$data,TRUE); 
        $pdfFilePath = "Venta-".$code.date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }
    
     public function downloadPDFVentaFel($code)
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'status' => '1',
        'code' => $code
        );
        $venta = $this->db->get_where('sales',array('code'=>$code))->row();
        if($venta->credito==1){
            $html = $this->load->view('backend/viewspdf/fac_cambiaria.php',$data,TRUE); 
        }else{
           $html = $this->load->view('backend/viewspdf/ventafel.php',$data,TRUE);     
        }
        
        
        $pdfFilePath = "Venta-".$code.date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }
    
    public function downloadPDFReciboVenta($code)
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'status' => '1',
        'code' => $code
        );
        $html = $this->load->view('backend/viewspdf/reciboVenta1.php',$data,TRUE); 
        $pdfFilePath = "Venta-".$code.date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
        exit();
    }
    
    public function downloadPDFReciboVenta1($code)
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'status' => '1',
        'code' => $code
        );
        $html = $this->load->view('backend/viewspdf/reciboVenta1.php',$data,TRUE); 
        $pdfFilePath = "Venta-".$code.date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
        exit();
    }


    public function downloadPDFCompras($initial, $final)
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
            'status' => '1',
            'initial' => $initial,
            'final' => $final
        );
        $html = $this->load->view('backend/viewspdf/compras.php',$data,TRUE); 
        $pdfFilePath = "Compras-".date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }

    public function downloadPDFCompra($code)
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'status' => '1',
        'code' => $code
        );
        $compra = $this->db->get_where('shopping', array('code' => $code))->row();
        // type 3 = solicitud: documento sin precios/descuentos
        if ($compra && (int)$compra->type === 3) {
            $html = $this->load->view('backend/viewspdf/solicitud_compra.php',$data,TRUE);
            $pdfFilePath = "Solicitud-".$code.date('d/m/Y H:i:s').".pdf";
        } else {
            $html = $this->load->view('backend/viewspdf/compra.php',$data,TRUE);
            $pdfFilePath = "Compra-".$code.date('d/m/Y H:i:s').".pdf";
        }
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }

    public function downloadPDFEntregas()
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'status' => '1'
        );
        $html = $this->load->view('backend/viewspdf/entregas.php',$data,TRUE); 
        $pdfFilePath = "Entregas-".date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }

    public function downloadPDFEntrega($code)
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'status' => '1',
        'code' => $code
        );
        $html = $this->load->view('backend/viewspdf/entrega.php',$data,TRUE); 
        $pdfFilePath = "Entrega-".$code.date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }

    public function downloadPDFCierreEntregas($date_initial = '', $date_final = '')
    {
        if ($date_initial == '' || $date_initial == '0') $date_initial = date('Y-m-d');
        if ($date_final == '' || $date_final == '0') $date_final = date('Y-m-d');
        $cierre = $this->get_cierre_entregas($date_initial, $date_final);
        $data = array(
            'cierre' => $cierre,
            'date_initial' => $date_initial,
            'date_final' => $date_final
        );
        $html = $this->load->view('backend/viewspdf/cierre_entregas.php', $data, TRUE);
        $pdfFilePath = 'cierre_entregas-'.date('d-m-Y_H-i-s').'.pdf';
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8', 'A4-L');
        $mpdf->packTableData = true;
        $css = '';
        if (preg_match('/<style[^>]*>(.*?)<\/style>/is', $html, $m)) {
            $css = trim($m[1]);
            $html = preg_replace('/<style[^>]*>.*?<\/style>/is', '', $html);
        }
        if ($css !== '') $mpdf->WriteHTML($css, 1);
        $mpdf->WriteHTML($html, 2);
        $mpdf->Output($pdfFilePath, 'I');
    }

    public function downloadPDFCreditos()
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'status' => '1'
        );
        $html = $this->load->view('backend/viewspdf/creditos.php',$data,TRUE); 
        $pdfFilePath = "Creditos-".date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }

    /** Estado de cuenta de créditos por cliente (detalles_creditos). */
    public function downloadPDFEstadoCuentaCredito($client_id)
    {
        $this->ensure_sales_credit_days_columns();
        $data = array(
            'status' => '1',
            'client_id' => (int)$client_id
        );
        $html = $this->load->view('backend/viewspdf/estado_cuenta_credito.php', $data, TRUE);
        $pdfFilePath = 'Estado_Cuenta_Credito_'.$client_id.'_'.date('d-m-Y_H-i-s').'.pdf';
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8', 'A4-L');
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html, 2);
        $mpdf->Output($pdfFilePath, 'I');
    }

    public function downloadExcelEstadoCuentaCredito($client_id)
    {
        $this->ensure_sales_credit_days_columns();
        $moneda = $this->get_info('moneda');
        $cliente = $this->db->get_where('client', array('client_id' => (int)$client_id))->row();
        $creditos = $this->get_credits_client($client_id)->result_array();
        $hoy_ts = strtotime(date('Y-m-d'));

        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $sheet = $objPHPExcel->getActiveSheet();
        $sheet->setTitle('Estado cuenta credito');

        $sheet->setCellValue('A1', 'ESTADO DE CUENTA #CREDITO');
        $sheet->setCellValue('A2', 'Cliente: '.($cliente ? trim($cliente->name.' '.$cliente->last_name) : ''));
        $sheet->setCellValue('A3', 'NIT: '.($cliente ? $cliente->nit : ''));
        $sheet->setCellValue('A4', 'Fecha Impresion: '.date('d/m/Y H:i'));

        $headers = array('ID','NUMERO','SERIE','ENVIO','NUMERO FEL','FECHA','DIAS CREDITO','DIAS RESTANTES','VENCIMIENTO','ESTADO','TOTAL','MORA','ABONADO','SALDO');
        $col = 'A';
        foreach ($headers as $h) {
            $sheet->setCellValue($col.'6', $h);
            $col++;
        }

        $r = 7;
        $sum_total = 0; $sum_mora = 0; $sum_abonado = 0; $sum_saldo = 0;
        foreach ($creditos as $row) {
            $total = floatval($row['total']);
            $abonado = floatval($row['total_pagado']);
            $saldo = max(0, $total - $abonado);
            $mora = 0;
            $dias = isset($row['dias_credito']) ? (int)$row['dias_credito'] : 0;
            $due = !empty($row['date_due']) ? $row['date_due'] : $this->calculate_sale_date_due($row['date'], $dias);
            if ($dias <= 0 && !empty($due) && !empty($row['date']) && $row['date'] !== '0000-00-00') {
                $dias = (int)round((strtotime($due) - strtotime($row['date'])) / 86400);
                if ($dias < 0) $dias = 0;
            }
            $dias_rest = '';
            $due_fmt = '';
            if (!empty($due) && $due !== '0000-00-00') {
                $due_fmt = date('d/m/Y', strtotime($due));
                $dias_rest = (int)floor((strtotime($due) - $hoy_ts) / 86400);
            }
            $estado_txt = 'PENDIENTE';
            if ((int)$row['estado'] === 3) $estado_txt = 'ANULADO';
            elseif ((int)$row['estado'] === 2 || $saldo <= 0) $estado_txt = 'PAGADO';
            elseif ($dias_rest !== '' && $dias_rest < 0 && $saldo > 0) $estado_txt = 'VENCIDO';

            $numero_fel = !empty($row['numero_fel']) ? $row['numero_fel'] : '---';
            $serie_fel = !empty($row['serie_fel']) ? $row['serie_fel'] : '---';
            $numero = !empty($row['numero_fel']) ? $row['numero_fel'] : (!empty($row['code']) ? $row['code'] : $row['sales_id']);
            $envio = (!empty($row['shipping']) && (int)$row['shipping'] > 0) ? 'Si' : '---';

            $sheet->setCellValue('A'.$r, (int)$row['sales_id']);
            $sheet->setCellValue('B'.$r, $numero);
            $sheet->setCellValue('C'.$r, $serie_fel);
            $sheet->setCellValue('D'.$r, $envio);
            $sheet->setCellValue('E'.$r, $numero_fel);
            $sheet->setCellValue('F'.$r, date('d/m/Y', strtotime($row['date'])));
            $sheet->setCellValue('G'.$r, (int)$dias);
            $sheet->setCellValue('H'.$r, $dias_rest === '' ? '' : $dias_rest);
            $sheet->setCellValue('I'.$r, $due_fmt);
            $sheet->setCellValue('J'.$r, $estado_txt);
            $sheet->setCellValue('K'.$r, round($total, 2));
            $sheet->setCellValue('L'.$r, round($mora, 2));
            $sheet->setCellValue('M'.$r, round($abonado, 2));
            $sheet->setCellValue('N'.$r, round($saldo, 2));
            $sum_total += $total; $sum_mora += $mora; $sum_abonado += $abonado; $sum_saldo += $saldo;
            $r++;
        }
        $sheet->setCellValue('J'.$r, 'TOTALES');
        $sheet->setCellValue('K'.$r, round($sum_total, 2));
        $sheet->setCellValue('L'.$r, round($sum_mora, 2));
        $sheet->setCellValue('M'.$r, round($sum_abonado, 2));
        $sheet->setCellValue('N'.$r, round($sum_saldo, 2));

        foreach (range('A', 'N') as $columnID) {
            $sheet->getColumnDimension($columnID)->setAutoSize(true);
        }

        header('Pragma: public');
        header('Expires: 0');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
        header('Content-Type: application/force-download');
        header('Content-Type: application/octet-stream');
        header('Content-Type: application/download');
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="Estado_Cuenta_Credito_'.$client_id.'_'.date('d-m-y_H-i-s').'.xlsx"');
        header('Content-Transfer-Encoding: binary ');
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel);
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }

    /** Estado de cuenta de créditos por proveedor. */
    public function downloadPDFEstadoCuentaCreditoProveedor($provider_id)
    {
        $this->ensure_shopping_credit_days_columns();
        $data = array(
            'status' => '1',
            'provider_id' => (int)$provider_id
        );
        $html = $this->load->view('backend/viewspdf/estado_cuenta_credito_proveedor.php', $data, TRUE);
        $pdfFilePath = 'Estado_Cuenta_Credito_Proveedor_'.$provider_id.'_'.date('d-m-Y_H-i-s').'.pdf';
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8', 'A4-L');
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html, 2);
        $mpdf->Output($pdfFilePath, 'I');
    }

    public function downloadExcelEstadoCuentaCreditoProveedor($provider_id)
    {
        $this->ensure_shopping_credit_days_columns();
        $proveedor = $this->db->get_where('provider', array('provider_id' => (int)$provider_id))->row();
        $creditos = $this->get_credits_provider($provider_id)->result_array();
        $hoy_ts = strtotime(date('Y-m-d'));

        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $sheet = $objPHPExcel->getActiveSheet();
        $sheet->setTitle('Credito proveedor');

        $sheet->setCellValue('A1', 'ESTADO DE CUENTA #CREDITO PROVEEDOR');
        $sheet->setCellValue('A2', 'Proveedor: '.($proveedor ? $proveedor->name : ''));
        $sheet->setCellValue('A3', 'NIT: '.($proveedor && !empty($proveedor->nit) ? $proveedor->nit : ''));
        $sheet->setCellValue('A4', 'Fecha Impresion: '.date('d/m/Y H:i'));

        $headers = array('ID','CODIGO','FACTURA','FECHA','DIAS CREDITO','DIAS RESTANTES','VENCIMIENTO','ESTADO','TOTAL','MORA','ABONADO','SALDO');
        $col = 'A';
        foreach ($headers as $h) {
            $sheet->setCellValue($col.'6', $h);
            $col++;
        }

        $r = 7;
        $sum_total = 0; $sum_mora = 0; $sum_abonado = 0; $sum_saldo = 0;
        foreach ($creditos as $row) {
            $total = floatval($row['total']);
            $abonado = floatval($row['total_pagado']);
            $saldo = max(0, $total - $abonado);
            $mora = 0;
            $dias = isset($row['dias_credito']) ? (int)$row['dias_credito'] : 0;
            $due = !empty($row['date_due']) ? $row['date_due'] : $this->calculate_sale_date_due($row['date'], $dias);
            if ($dias <= 0 && !empty($due) && !empty($row['date']) && $row['date'] !== '0000-00-00') {
                $dias = (int)round((strtotime($due) - strtotime($row['date'])) / 86400);
                if ($dias < 0) $dias = 0;
            }
            $dias_rest = '';
            $due_fmt = '';
            if (!empty($due) && $due !== '0000-00-00') {
                $due_fmt = date('d/m/Y', strtotime($due));
                $dias_rest = (int)floor((strtotime($due) - $hoy_ts) / 86400);
            }
            $estado_txt = 'PENDIENTE';
            if ((int)$row['credito'] === 0 || $saldo <= 0) $estado_txt = 'PAGADO';
            elseif ($dias_rest !== '' && $dias_rest < 0 && $saldo > 0) $estado_txt = 'VENCIDO';

            $sheet->setCellValue('A'.$r, (int)$row['shopping_id']);
            $sheet->setCellValue('B'.$r, $row['code']);
            $sheet->setCellValue('C'.$r, !empty($row['factura']) ? $row['factura'] : '---');
            $sheet->setCellValue('D'.$r, date('d/m/Y', strtotime($row['date'])));
            $sheet->setCellValue('E'.$r, (int)$dias);
            $sheet->setCellValue('F'.$r, $dias_rest === '' ? '' : $dias_rest);
            $sheet->setCellValue('G'.$r, $due_fmt);
            $sheet->setCellValue('H'.$r, $estado_txt);
            $sheet->setCellValue('I'.$r, round($total, 2));
            $sheet->setCellValue('J'.$r, round($mora, 2));
            $sheet->setCellValue('K'.$r, round($abonado, 2));
            $sheet->setCellValue('L'.$r, round($saldo, 2));
            $sum_total += $total; $sum_mora += $mora; $sum_abonado += $abonado; $sum_saldo += $saldo;
            $r++;
        }
        $sheet->setCellValue('H'.$r, 'TOTALES');
        $sheet->setCellValue('I'.$r, round($sum_total, 2));
        $sheet->setCellValue('J'.$r, round($sum_mora, 2));
        $sheet->setCellValue('K'.$r, round($sum_abonado, 2));
        $sheet->setCellValue('L'.$r, round($sum_saldo, 2));

        foreach (range('A', 'L') as $columnID) {
            $sheet->getColumnDimension($columnID)->setAutoSize(true);
        }

        header('Pragma: public');
        header('Expires: 0');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
        header('Content-Type: application/force-download');
        header('Content-Type: application/octet-stream');
        header('Content-Type: application/download');
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="Estado_Cuenta_Credito_Proveedor_'.$provider_id.'_'.date('d-m-y_H-i-s').'.xlsx"');
        header('Content-Transfer-Encoding: binary ');
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel);
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }

    public function downloadPDFCredito($code)
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'status' => '1',
        'code' => $code
        );
        $venta = $this->db->get_where('sales',array('code'=>$code))->row();
        if($venta->FEL==1){
            $html = $this->load->view('backend/viewspdf/fac_cambiaria.php',$data,TRUE); 
        }else{
           $html = $this->load->view('backend/viewspdf/reciboVenta1.php',$data,TRUE); 
        }
        
        $pdfFilePath = "Creditos-".$code.date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }

    public function printRecibopago($code)
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'status' => '1',
        'code' => $code
        );
        $html = $this->load->view('backend/viewspdf/recibo_pago_credito.php',$data,TRUE); 
        $pdfFilePath = "Creditos-Recibo ".$code.date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }

    public function downloadPDFAlertas()
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'status' => '1'
        );
        $html = $this->load->view('backend/viewspdf/alertas.php',$data,TRUE); 
        $pdfFilePath = "Alertas-".date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }

    public function downloadPDFIngresos()
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'status' => '1'
        );
        $html = $this->load->view('backend/viewspdf/ingresos.php',$data,TRUE); 
        $pdfFilePath = "Ingresos-".date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }

    public function downloadPDFingreso($ID)
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'status' => '1',
        'ID' => $ID
        );
        $html = $this->load->view('backend/viewspdf/ingreso.php',$data,TRUE); 
        $pdfFilePath = "Ingreso-".date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }
    
    public function downloadPDFEgresos($status)
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'status' => $status
        );
        $state = '';
        if ($status == 1) {
            $state = 'activos';
        }
        elseif ($status == 0) {
            $state = 'anulados';
        }
        $html = $this->load->view('backend/viewspdf/egresos.php',$data,TRUE); 
        $pdfFilePath = "Egresos-".$state."-".date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }

    public function downloadPDFVentasAnuladas()
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'status' => '1',
        );
        $html = $this->load->view('backend/viewspdf/anuladas.php',$data,TRUE); 
        $pdfFilePath = "Anuladas-".date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }

    public function downloadPDFEnvios()
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'status' => '1',
        );
        $html = $this->load->view('backend/viewspdf/envios.php',$data,TRUE); 
        $pdfFilePath = "EnviosPendientes-".date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");
    }

    public function downloadPDFCashHistory($date_initial = '', $date_final = '')
    {
        $branch_id = $this->session->userdata('branch_id');
        if ($date_initial == '' || $date_initial == '0') $date_initial = date('Y-m-d');
        if ($date_final == '' || $date_final == '0') $date_final = date('Y-m-d');
        $date_initial = date('Y-m-d', strtotime($date_initial));
        $date_final = date('Y-m-d', strtotime($date_final));

        $this->ensure_caja_tables();
        $rows = $this->db->query(
            "SELECT * FROM `cash_history`
             WHERE branch_id = ?
             AND DATE(date_close) >= DATE(?)
             AND DATE(date_close) <= DATE(?)
             ORDER BY date_close DESC, time_close DESC",
            array((int)$branch_id, $date_initial, $date_final)
        )->result_array();

        $detalles = array();
        foreach ($rows as $r) {
            $det = $this->get_detalle_corte_caja($r['id']);
            if ($det !== false) {
                $detalles[] = $det;
            }
        }

        $data = array(
            'branch_id' => $branch_id,
            'date_initial' => $date_initial,
            'date_final' => $date_final,
            'rows' => $rows,
            'detalles' => $detalles
        );
        $html = $this->load->view('backend/viewspdf/cash_history.php', $data, TRUE);
        $pdfFilePath = "resumen_cortes_caja-".date('d-m-Y_H-i-s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8', 'A4');
        $mpdf->packTableData = true;
        // mode 2 (HTML only) dumps <style> as visible text; parse CSS separately
        $css = '';
        if (preg_match('/<style[^>]*>(.*?)<\/style>/is', $html, $m)) {
            $css = trim($m[1]);
            $html = preg_replace('/<style[^>]*>.*?<\/style>/is', '', $html);
        }
        if ($css !== '') {
            $mpdf->WriteHTML($css, 1);
        }
        $mpdf->WriteHTML($html, 2);
        $mpdf->Output($pdfFilePath, "I");
    }

    public function downloadPDFTraslado($traslado_id)
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
            'traslado_id' => $traslado_id
        );
        $html = $this->load->view('backend/viewspdf/traslado.php',$data,TRUE); 
        $pdfFilePath = "Traslado-".date('d-m-Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
        exit();
    }
    
    function printVoucherSale($code)
    {
        $hoy = date("Y-m-d-H-i-s");
        $data['code'] = $code;
        $html = $this->load->view('backend/viewspdf/voucherSale.php',$data,TRUE);
        $pdfFilePath = "voucher-venta-$hoy.pdf";
        $this->load->library('M_pdf');
        $fel      = $this->db->get_where('sales',array('code'=>$code))->row()->FEL;
        $products = $this->db->get_where('product_details',array('activity_ref'=>$code))->num_rows();
        $normal = 110;
        if($fel)
        {
            $normal = 190;
        }
        $height = ($products*15) + $normal;
        
        $mpdf = new mPDF('utf-8', [80,$height], 0, '', 3, 3, 1, 5, 0, 0); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");
    }
    
    function printVoucherShop($code)
    {
        $hoy = date("Y-m-d-H-i-s");
        $data['code'] = $code;
        $html = $this->load->view('backend/viewspdf/voucherShop.php',$data,TRUE);
        $pdfFilePath = "voucher-compra-$hoy.pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8', [58,200], 0, '', 3, 3, 5, 5, 0, 0); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");
    }

    public function downloadPDFIncrease($ini,$final)
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'status' => '1',
        'ini'=>$ini,
        'final'=>$final
        );
        $html = $this->load->view('backend/viewspdf/increases.php',$data,TRUE); 
        $pdfFilePath = "reporte_ingresos_existencia-".date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }

    public function downloadPDFIncreaseDetails($ini,$final)
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
        'status' => '1',
        'ini'=>$ini,
        'final'=>$final
        );
        $html = $this->load->view('backend/viewspdf/increases_details.php',$data,TRUE); 
        $pdfFilePath = "reporte_ingresos_existencia-".date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }

    public function downloadPDFIngresoDetalles($increase_id)
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
            'increase_id' => $increase_id
        );
        $html = $this->load->view('backend/viewspdf/ingreso_detalles.php',$data,TRUE); 
        $pdfFilePath = "reporte_ingreso_detalles-".date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }

    public function downloadPDFLosseDetails($losse_return_id)
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
            'losse_return_id' => $losse_return_id
        );
        $html = $this->load->view('backend/viewspdf/perdida_detalles.php',$data,TRUE); 
        $pdfFilePath = "reporte_perdida_details-".date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }

    public function downloadPDFLosseDateDetails($initial, $final)
    {
        $hoy = date('d-m-Y_h:i:s');
        $data = array(
            'initial' => $initial,
            'final' => $final
        );
        $html = $this->load->view('backend/viewspdf/perdida_detalles_fecha.php',$data,TRUE); 
        $pdfFilePath = "reporte_perdida_detalles_fechas-".date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4'); 
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");  
    }

    public function downloadPDFDevolucionDetails($losse_return_id)
    {
        $data = array(
            'losse_return_id' => $losse_return_id
        );
        $html = $this->load->view('backend/viewspdf/devolucion_detalles.php',$data,TRUE);
        $pdfFilePath = "reporte_devolucion_details-".date('d/m/Y H:i:s').".pdf";
        $this->load->library('M_pdf');
        $mpdf = new mPDF('utf-8','A4');
        $mpdf->packTableData = true;
        $mpdf->WriteHTML($html,2);
        $mpdf->Output($pdfFilePath, "I");
    }

    public function downloadExcelDevolucionDetallesFechas($initial, $final)
    {
        PHPExcel_Cell::setValueBinder(new PHPExcel_Cell_AdvancedValueBinder());

        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', '#');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Transacción');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Fecha');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Código');
        $objPHPExcel->getActiveSheet()->setCellValue('E1', 'Producto');
        $objPHPExcel->getActiveSheet()->setCellValue('F1', 'Unidades');
        $objPHPExcel->getActiveSheet()->setCellValue('G1', 'Costo');
        $objPHPExcel->getActiveSheet()->setCellValue('H1', 'Total');

        foreach(range('A','H') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a = 2; $b =2; $c =2; $d =2; $e =2; $f =2; $g =2;$h =2;
        $moneda = $this->get_info("moneda"); $cont = 1; $total = 0;

        $query = $this->get_returns_products($initial, $final);
        foreach($query->result_array() as $data)
        {
            $rows = json_decode($data['lotes'], true); $sub = 0;
            if (!is_array($rows)) continue;
            foreach($rows as $row){
                $sub = 0;
                if ($row['amount'] > 0) {
                    $prod = $this->db->get_where('products', array('products_id'=>$row['product']))->row_array();
                    $sub = $row['amount']*$row['price'];
                    $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $cont++);
                    $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $data['code']);
                    $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, date("d/m/Y", strtotime($data['datetime'])));
                    $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, $prod['code']);
                    $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, $prod['name']);
                    $objPHPExcel->getActiveSheet()->setCellValue('F'.$f++, $row['amount']);
                    $objPHPExcel->getActiveSheet()->setCellValue('G'.$g++, $moneda.$row['price']);
                    $objPHPExcel->getActiveSheet()->setCellValue('H'.$h++, $moneda.number_format($sub,2,'.',','));
                    $total += $sub;
                }
            }
        }

        $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, '');
        $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, '');
        $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, '');
        $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, '');
        $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, '');
        $objPHPExcel->getActiveSheet()->setCellValue('F'.$f++, '');
        $objPHPExcel->getActiveSheet()->setCellValue('G'.$g++, 'TOTAL');
        $objPHPExcel->getActiveSheet()->setCellValue('H'.$h++, $moneda.number_format($total,2,'.',','));

        $objPHPExcel->getActiveSheet()->setTitle('Devoluciones');

        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="devoluciones_detalles_'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel);
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }

    /* end pdf */
    
    function get_increases($initial,$final) {
        $branch_id = $this->session->userdata('branch_id');
        return $this->db->query("SELECT * FROM `increase` WHERE (branch_id = '$branch_id' OR branch_id = 0) AND status = 1 AND DATE(datetime) >= DATE('$initial') AND DATE(datetime) <= DATE('$final') ORDER BY datetime ASC");
    }
    
    function get_increases_details($initial,$final) {
        $branch_id = $this->session->userdata('branch_id');
        return $this->db->query("SELECT i.code, i.datetime, i.branch_id, i.responsable, d.products_id, d.amount, d.cost, d.products_id_2 FROM increase AS i INNER JOIN product_details AS d ON i.code = d.activity_ref WHERE (i.branch_id = '$branch_id' OR i.branch_id = 0) AND i.status = 1 AND d.status = 1 AND DATE(datetime) >= DATE('$initial') AND DATE(datetime) <= DATE('$final') ORDER BY i.datetime DESC");
    }
    
    function get_increases_total($initial, $final) {
        $branch_id = $this->session->userdata('branch_id');
        return $this->db->query("SELECT SUM(total) AS total FROM increase WHERE (branch_id = '$branch_id' OR branch_id = 0) AND status = 1 AND DATE(datetime) >= DATE('$initial') AND DATE(datetime) <= DATE('$final')")->row()->total;
    }
    
    function get_losses_products($initial, $final) {
        $branch_id = $this->session->userdata('branch_id');
        return $this->db->query("SELECT * FROM losse_returns WHERE (branch_id = '$branch_id' OR branch_id = 0) AND status = 1 AND concept != 'Devolución' AND (concept = 'Pérdida' OR type = 2) AND DATE(datetime) >= DATE('$initial') AND DATE(datetime) <= DATE('$final')");
    }
    
    function get_losses_total($initial, $final) {
        $branch_id = $this->session->userdata('branch_id');
        return $this->db->query("SELECT SUM(loss) AS total FROM losse_returns WHERE (branch_id = '$branch_id' OR branch_id = 0) AND status = 1 AND concept != 'Devolución' AND (concept = 'Pérdida' OR type = 2) AND DATE(datetime) >= DATE('$initial') AND DATE(datetime) <= DATE('$final')")->row()->total;
    }

    function get_returns_products($initial, $final) {
        $branch_id = $this->session->userdata('branch_id');
        return $this->db->query("SELECT * FROM losse_returns WHERE (branch_id = '$branch_id' OR branch_id = 0) AND status = 1 AND concept = 'Devolución' AND DATE(datetime) >= DATE('$initial') AND DATE(datetime) <= DATE('$final')");
    }

    function get_returns_total($initial, $final) {
        $branch_id = $this->session->userdata('branch_id');
        return $this->db->query("SELECT SUM(loss) AS total FROM losse_returns WHERE (branch_id = '$branch_id' OR branch_id = 0) AND status = 1 AND concept = 'Devolución' AND DATE(datetime) >= DATE('$initial') AND DATE(datetime) <= DATE('$final')")->row()->total;
    }
    
    function get_expired_products() {
        $branch_id = $this->session->userdata('branch_id');
        return $this->db->query("SELECT * FROM `lotes` WHERE status = 1 AND DATE(fecha_vencimiento) <= DATE(NOW()) AND branch_id = '$branch_id' AND existencia > 0 ORDER BY fecha_vencimiento ASC");
        // return $this->db->get_where("losse_returns", array('branch_id'=>$branch_id, 'status'=>1, 'concept'=>"Pérdida"));
    }
    
    function get_expired_total() {
        $branch_id = $this->session->userdata('branch_id');
        return $this->db->query("SELECT SUM(IFNULL(existencia,0) * IFNULL(precio,0)) AS total FROM `lotes` WHERE status = 1 AND DATE(fecha_vencimiento) <= DATE(NOW()) AND branch_id = '$branch_id' AND existencia > 0 ORDER BY fecha_vencimiento ASC")->row()->total;
    }
    
    function get_expired_products_dates($initial, $final) {
        $branch_id = $this->session->userdata('branch_id');
        return $this->db->query("SELECT * FROM `lotes` WHERE status = 1 AND DATE(fecha_vencimiento) >= DATE('$initial') AND DATE(fecha_vencimiento) <= DATE('$final') AND branch_id = '$branch_id' AND existencia > 0 ORDER BY fecha_vencimiento ASC");
        // return $this->db->get_where("losse_returns", array('branch_id'=>$branch_id, 'status'=>1, 'concept'=>"Pérdida"));
    }
    
    function get_expired_total_dates($initial, $final) {
        $branch_id = $this->session->userdata('branch_id');
        return $this->db->query("SELECT SUM(IFNULL(existencia,0) * IFNULL(precio,0)) AS total FROM `lotes` WHERE status = 1 AND DATE(fecha_vencimiento) >= DATE('$initial') AND DATE(fecha_vencimiento) <= DATE('$final') AND DATE(fecha_vencimiento) <= DATE(NOW()) AND branch_id = '$branch_id' AND existencia > 0 ORDER BY fecha_vencimiento ASC")->row()->total;
    }
    
    
    
    function get_transports()
    {
        return $this->db->get_where('transport', array('status<>' => '0'));
    }

    function get_transportservices()
    {
        return $this->db->get('service_transport');
    }
    
    function create_transport()
    {
        $data['name']           = $this->input->post('name_transport');
        $data['license_plate']  = $this->input->post('license_plate');
        $data['km']             = $this->input->post('km');
        $data['responsable']    = $this->input->post('responsable');
        $data['next_service']   = date("Y-m-d", strtotime($this->input->post('next_service')));
        $data['notes']          = $this->input->post('notes');
        $data['status']         = 1;
        $data['branch_id']      = $this->session->userdata('branch_id');
        $this->db->insert('transport', $data);
        $message = 'Ha ingresado un nuevo transporte denominado '.$this->input->post('name_transport');
        $this->insert_binnacle($message);
        $message2 = 'Ha ingresado un nuevo transporte denominado '.$this->input->post('name_transport').', y su proximo servicio es en la fecha: '.$this->input->post('next_service');
        $this->insert_notification($message2, base64_encode('admin/transporte/'), 'transportes', 'Transporte_servicio');
    }
    
    
    function update_transport($id_tr)
    {
        $data['name']           = $this->input->post('name_transport');
        $data['license_plate']  = $this->input->post('license_plate');
        $data['km']             = $this->input->post('km');
        $data['responsable']    = $this->input->post('responsable');
        $data['next_service']   = date("Y-m-d", strtotime($this->input->post('next_service')));
        $data['notes']          = $this->input->post('notes');
        $this->db->where('transport_id', $id_tr);
        $this->db->update('transport', $data);
        
        $message = 'Ha actualizado el transporte con ID: '.$id_tr;
        $this->insert_binnacle($message);
        
    }
    
    function delete_transport($id_tr)
    {
        $data['status']        = 0;
        $this->db->where('transport_id', $id_tr);
        $this->db->update('transport', $data);
        
        $message = 'Ha elimado el transporte con ID '.$id_tr;
        $this->insert_binnacle($message);
    }
    
    
    function get_services_transports($id_transport)
    {
        return $this->db->get_where('service_transport', array('transport_id' => $id_transport));
    }
    
    
    function get_accounts_bank()
    {
        return $this->db->get_where('account_bank', array('status' => '1'));
    }

    function get_accounts_to_pay()
    {
        $branch_id = $this->session->userdata('branch_id');
        $this->db->where('status', 1);
        $this->db->group_start();
        $this->db->where('bank_id !=', 0);
        $this->db->or_where('bank_id IS NULL', NULL, FALSE);
        $this->db->group_end();
        $this->db->group_start();
        $this->db->where('branch_id', $branch_id);
        $this->db->or_where('branch_id', 0);
        $this->db->group_end();
        return $this->db->get('account_bank');
    }
    
    function get_expenses()
    {
        return $this->db->order_by('datetime', 'DESC')->get_where('expense', array('status' => '1', 'branch_id' => $this->session->userdata('branch_id')));
    }
    
    function expenses_canceled()
    {
        return $this->db->order_by('datetime', 'DESC')->get_where('expense', array('status' => '0', 'branch_id' => $this->session->userdata('branch_id')));
    }
    
    
    function create_service($transport_id)
    {
        $branch_id = $this->session->userdata('branch_id');
        $datetime = date('Y-m-d H:i:s');
        $data['transport_id']   = $transport_id;
        $data['date']           = date("Y-m-d", strtotime($this->input->post('fecha')));
        $data['datetime']       = $datetime;
        $data['next_service']   = date("Y-m-d", strtotime($this->input->post('fecha_prox')));
        $data['price']          = $this->input->post('precio');
        $data['responsable']    = $this->input->post('responsable');
        $data['place_service']  = $this->input->post('provider');
        $data['details']        = $this->input->post('details');
        $data['payment_method'] = $this->input->post('origin');
        $data['account_bank_id'] = $this->input->post('account_bank');
        $this->db->insert('service_transport', $data);
        $data33['reference_id'] = $this->db->insert_id();
        $data33['table_reference'] = 'service_transport';
         
        $data22['next_service']  = date("Y-m-d", strtotime($this->input->post('fecha_prox')));
        $this->db->where('transport_id', $transport_id);
        $this->db->update('transport', $data22);
       
        $message    = 'Ha ingresado un nuevo detalle de servicio para el transporte con ID '.$transport_id.' y con Precio: '.$this->input->post('precio');
        $this->insert_binnacle($message);
         
        $data33['date']         = date("Y-m-d", strtotime($this->input->post('fecha')));
        $data33['amount']       = $this->input->post('precio');
        $data33['responsable']  = $this->input->post('responsable');
        $data33['provider']     = $this->input->post('provider');

        if ($this->input->post('origin') == 0) {
            $cuenta = $this->db->get_where('account_bank', array('bank_id'=>0,'status'=>1,'branch_id'=>$branch_id))->row_array();
            $data33['origin']       = 0;
        }
        else{
            $cuenta = $this->db->get_where('account_bank', array('account_bank_id'=>$this->input->post('account_bank')))->row_array();
            $data33['origin']       = $this->input->post('account_bank');
        }
        $data33['saldo_inicial'] = $cuenta['current_balance'];
        $saldo = $cuenta['saldo_inicial'] - $this->input->post('precio');
        $data33['nuevo_saldo'] = $saldo;
        $data44['current_balance'] = $saldo;

        $this->db->where('account_bank_id', $cuenta['account_bank_id']);
        $this->db->update('account_bank', $data44);

        $data33['details']   = 'Egreso por servicio de vehículo de transporte';
        $data33['datetime']  = $datetime;
        $data33['admin_id']  = $this->session->userdata('login_user_id');
        $data33['branch_id'] = $branch_id;
        $data33['week']      = date('W');
        $data33['month']     = date('m');
        $data33['year']      = date('Y');
        
        $this->db->insert('expense', $data33);
    }
    
    
    function create_account_bank()
    {
        if($this->input->post('bank') < 0 && $this->input->post('name_bank') != ''){
            $bank['name']= $this->input->post('name_bank');
            $this->db->insert('bank', $bank);    
            $bank_id = $this->db->insert_id();
        } else{
            $bank_id = $this->input->post('bank');
        }
        
        $data['bank_id']         = $bank_id;
        $data['branch_id']       = $this->input->post('branch');
        $data['name_account']    = $this->input->post('property');
        $data['no_account']      = $this->input->post('no_account');
        $data['type']            = $this->input->post('type_account');
        $data['currency']        = $this->input->post('currency');
        $data['current_balance'] = $this->input->post('current_balance');
        $this->db->insert('account_bank', $data);
        
        $message    = 'Ha ingresado una nueva cuenta de banco denominada '.$this->input->post('property').' del banco con ID: '.$bank_id;
        $this->insert_binnacle($message);

        $this->insert_notification($message, base64_encode('admin/cuentas/bancarias/'), 'cuentas_bancarias', 'Cuenta_bancaria');
    }
    
    
    function update_account_bank($account_id)
    {
        $data['name_account']    = $this->input->post('property');
        $data['no_account']      = $this->input->post('no_account');
        $data['branch_id']       = $this->input->post('branch');
        $data['current_balance'] = $this->input->post('sld');
        $this->db->where('account_bank_id', $account_id);
        $this->db->update('account_bank', $data);
        
        $message    = 'Ha modificado la cuenta bancaria registrada con ID: '.$account_id;
        $this->insert_binnacle($message);
    }
    
    function delete_account_bank($account_id)
    {
        $data['status']         = 0;
        $this->db->where('account_bank_id', $account_id);
        $this->db->update('account_bank', $data);
        
        $message    = 'Ha desactivado la cuenta bancaria registrada con ID: '.$account_id;
        $this->insert_binnacle($message);
    }
    
    function transfer_transaction_bank($account_id)
    {
        $balance1 = $this->db->get_where('account_bank', array('account_bank_id' => $account_id))->row()->current_balance;
        $balance2 = $this->db->get_where('account_bank', array('account_bank_id' => $this->input->post('destiny')))->row()->current_balance;
        
        if($this->input->post('amount') <= $balance1)
        {
            $data['date_time']              = date('Y-m-d H:i:s');
            $data['account_origin']         = $account_id;
            $data['account_destiny']        = $this->input->post('destiny');
            $data['amount']                 = $this->input->post('amount');
            $data['responsable']            = $this->session->userdata('login_user_id');
            $this->db->insert('transaction_accounts', $data);
            
            $data2['current_balance']         = $balance2 + $this->input->post('amount');
            if ($this->input->post('destiny') > 0) {
                $this->db->where('account_bank_id', $this->input->post('destiny'));
            } else {
                $this->db->where('bank_id', 0);
                $this->db->where('branch_id', $this->session->userdata('branch_id'));
            }
            $this->db->update('account_bank', $data2);
            
            $data3['current_balance']         = $balance1 - $this->input->post('amount');
            $this->db->where('account_bank_id', $account_id);
            $this->db->update('account_bank', $data3);
            
            $message    = 'Ha hecho un registro de transacción entre dos cuentas bancarias Origen ID: '.$account_id.' a la cuenta Destino ID: '.$this->input->post('destiny').' la cantidad de: '.$this->input->post('amount');
            $this->insert_binnacle($message);
        }
    }

    function get_admin()
    {   
        $admins = $this->db->get_where('admin')->result_array(); 
        $responsables = array();
       foreach($admins as $admin) {

           $sucursales = unserialize($admin['sucursal']);

           if(in_array($this->session->userdata('branch_id'), $sucursales))
           array_push($responsables,$admin);
       }

       return $responsables;
    }
    
    function update_settings()
    {
        $md5 = md5(date('d-m-y H:i:s'));
        if($_FILES['logo']['tmp_name'] != ''){
                
            $logo = $this->db->get_where('settings',array('type'=>'logo'))->row()->description;
            $data['description'] = $md5.str_replace(' ', '', $_FILES['logo']['name']);

            move_uploaded_file($_FILES["logo"]["tmp_name"], "uploads/img/". $md5.str_replace(' ', '', $_FILES['logo']['name']));
            
            $this->db->where('type', 'logo' );
            $this->db->update('settings', $data);

            unlink("uploads/img/".$logo);
        }


        $data['description'] = $this->input->post('theme');
        $this->db->where('type', 'theme' );
        $this->db->update('settings', $data);

        $data['description'] = $this->input->post('name');
        $this->db->where('type', 'name' );
        $this->db->update('settings', $data);

        $data['description'] = $this->input->post('slogan');
        $this->db->where('type', 'slogan' );
        $this->db->update('settings', $data);

        $data['description'] = $this->input->post('phone');
        $this->db->where('type', 'phone' );
        $this->db->update('settings', $data);
        
        $data['description'] = $this->input->post('regimen');
        $this->db->where('type', 'regimen' );
        $this->db->update('settings', $data);

        $data['description'] = $this->input->post('email');
        $this->db->where('type', 'email' );
        $this->db->update('settings', $data);

        $data['description'] = $this->input->post('cierre');
        $this->db->where('type', 'cierre' );
        $this->db->update('settings', $data);

        $data['description'] = $this->input->post('corte');
        $this->db->where('type', 'corte' );
        $this->db->update('settings', $data);

        $data['description'] = $this->input->post('monto_limite');
        $this->db->where('type', 'monto_limite');
        $this->db->update('settings', $data);

        $data['description'] = $this->input->post('moneda');
        $this->db->where('type', 'moneda');
        $this->db->update('settings', $data);

        $data['description'] = $this->input->post('horario_limite');
        $this->db->where('type', 'horario_limite' );
        $this->db->update('settings', $data);

        $data['description'] = $this->input->post('address');
        $this->db->where('type', 'address');
        $this->db->update('settings', $data);

        $data['description'] = $this->input->post('planilla');
        $this->db->where('type', 'planilla');
        $this->db->update('settings', $data);

        $data['description'] = $this->input->post('meta_mensual');
        $this->db->where('type', 'meta_mensual');
        $this->db->update('settings', $data);

        $data['description'] = $this->input->post('noti_email');
        $this->db->where('type', 'noti_email');
        $this->db->update('settings', $data);

        $data['description'] = $this->input->post('whatsapp');
        $this->db->where('type', 'whatsapp');
        $this->db->update('settings', $data);

        $data['description'] = $this->input->post('code');
        $this->db->where('type', 'code');
        $this->db->update('settings', $data);

        $data['description'] = $this->input->post('vencimiento');
        $this->db->where('type', 'vencimiento');
        $this->db->update('settings', $data);

        $data['description'] = $this->input->post('mayorista');
        $this->db->where('type', 'mayorista');
        $this->db->update('settings', $data);

        $data['description'] = $this->input->post('FEL');
        $this->db->where('type', 'FEL');
        $this->db->update('settings', $data);
        
        $data['description'] = str_replace('-','', $this->input->post('nit'));
        $this->db->where('type', 'nit');
        $this->db->update('settings', $data);
        
        $data['description'] = $this->input->post('name_fel');
        $this->db->where('type', 'name_fel');
        $this->db->update('settings', $data);
        
        $data['description'] = $this->input->post('jwt');
        $this->db->where('type', 'jwt');
        $this->db->update('settings', $data);

        $data['description'] = $this->input->post('nombreComercial');
        $this->db->where('type', 'nombreComercial');
        $this->db->update('settings', $data);

        $data['description'] = $this->input->post('direccionemisor');
        $this->db->where('type', 'direccionemisor');
        $this->db->update('settings', $data);

        $data['description'] = $this->input->post('codigoPostal');
        $this->db->where('type', 'codigoPostal');
        $this->db->update('settings', $data);

        $data['description'] = $this->input->post('municipio');
        $this->db->where('type', 'municipio');
        $this->db->update('settings', $data);

        $data['description'] = $this->input->post('departamento');
        $this->db->where('type', 'departamento' );
        $this->db->update('settings', $data);

        $message = 'Ha actualizado la configuración del sistema';
        $this->insert_binnacle($message);
        
    }

    function get_info($type = '')
    {
        return $this->db->get_where('settings', array('type' => $type))->row()->description;
    }

    function ensure_caja_tables()
    {
        if (!$this->db->table_exists('caja_sesion')) {
            $this->db->query("CREATE TABLE IF NOT EXISTS `caja_sesion` (
              `caja_sesion_id` INT(11) NOT NULL AUTO_INCREMENT,
              `branch_id` INT(11) NOT NULL DEFAULT 0,
              `user_open` INT(11) NOT NULL DEFAULT 0,
              `user_close` INT(11) DEFAULT NULL,
              `opened_at` DATETIME NOT NULL,
              `closed_at` DATETIME DEFAULT NULL,
              `monto_apertura` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
              `monto_esperado` DECIMAL(14,2) DEFAULT NULL,
              `monto_cierre` DECIMAL(14,2) DEFAULT NULL,
              `diferencia` DECIMAL(14,2) DEFAULT NULL,
              `status` TINYINT(1) NOT NULL DEFAULT 1,
              `notes_open` TEXT NULL,
              `notes_close` TEXT NULL,
              PRIMARY KEY (`caja_sesion_id`),
              KEY `idx_caja_branch_status` (`branch_id`, `status`),
              KEY `idx_caja_user_status` (`branch_id`, `user_open`, `status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8");
        } else {
            // Asegurar índice por usuario si la tabla ya existía
            $idx = $this->db->query("SHOW INDEX FROM `caja_sesion` WHERE Key_name = 'idx_caja_user_status'");
            if ($idx->num_rows() == 0) {
                $this->db->query("ALTER TABLE `caja_sesion` ADD KEY `idx_caja_user_status` (`branch_id`, `user_open`, `status`)");
            }
        }
        if (!$this->db->table_exists('caja_movimiento')) {
            $this->db->query("CREATE TABLE IF NOT EXISTS `caja_movimiento` (
              `caja_movimiento_id` INT(11) NOT NULL AUTO_INCREMENT,
              `caja_sesion_id` INT(11) NOT NULL,
              `branch_id` INT(11) NOT NULL DEFAULT 0,
              `user_id` INT(11) NOT NULL DEFAULT 0,
              `tipo` VARCHAR(20) NOT NULL,
              `categoria` VARCHAR(40) NOT NULL,
              `metodo` VARCHAR(40) DEFAULT 'Efectivo',
              `amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
              `referencia` VARCHAR(120) DEFAULT NULL,
              `detalle` TEXT NULL,
              `created_at` DATETIME NOT NULL,
              PRIMARY KEY (`caja_movimiento_id`),
              KEY `idx_caja_mov_sesion` (`caja_sesion_id`),
              KEY `idx_caja_mov_branch` (`branch_id`, `created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8");
        }
        if ($this->db->table_exists('cash_history') && !$this->db->field_exists('caja_sesion_id', 'cash_history')) {
            $this->db->query("ALTER TABLE `cash_history` ADD COLUMN `caja_sesion_id` INT(11) NULL DEFAULT NULL AFTER `id`");
            $this->db->query("ALTER TABLE `cash_history` ADD INDEX `idx_cash_sesion` (`caja_sesion_id`)");
        }
    }

    function get_caja_abierta($branch_id = null, $user_id = null)
    {
        $this->ensure_caja_tables();
        if ($branch_id === null) {
            $branch_id = $this->session->userdata('branch_id');
        }
        if ($user_id === null) {
            $user_id = $this->session->userdata('login_user_id');
        }
        return $this->db->order_by('caja_sesion_id', 'DESC')
            ->get_where('caja_sesion', array(
                'branch_id' => (int)$branch_id,
                'user_open' => (int)$user_id,
                'status' => 1
            ), 1)
            ->row();
    }

    function abrir_caja($monto_apertura = null, $notes = null)
    {
        $this->ensure_caja_tables();
        $branch_id = $this->session->userdata('branch_id');
        $user_id = $this->session->userdata('login_user_id');
        if ($this->get_caja_abierta($branch_id, $user_id)) {
            return false;
        }

        if ($monto_apertura === null) {
            $monto_apertura = floatval($this->input->post('monto_apertura'));
        }
        if ($notes === null) {
            $notes = trim((string)$this->input->post('notes_open'));
        }
        if ($monto_apertura < 0) {
            $monto_apertura = 0;
        }

        $data = array(
            'branch_id' => $branch_id,
            'user_open' => $user_id,
            'opened_at' => date('Y-m-d H:i:s'),
            'monto_apertura' => $monto_apertura,
            'status' => 1,
            'notes_open' => $notes
        );
        $this->db->insert('caja_sesion', $data);
        $sesion_id = $this->db->insert_id();

        $this->registrar_movimiento_caja(
            'ingreso',
            'apertura',
            $monto_apertura,
            'SES-'.$sesion_id,
            'Apertura de caja',
            'Efectivo',
            $sesion_id
        );

        $message = 'Ha abierto su caja con monto inicial de '.$monto_apertura;
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/historial_cortes/'), 'registrar_cortes', 'Caja_apertura');
        return $sesion_id;
    }

    function registrar_movimiento_caja($tipo, $categoria, $amount, $referencia = '', $detalle = '', $metodo = 'Efectivo', $sesion_id = null)
    {
        $this->ensure_caja_tables();
        $branch_id = $this->session->userdata('branch_id');
        $user_id = $this->session->userdata('login_user_id');
        $sesion = null;
        if ($sesion_id) {
            $sesion = $this->db->get_where('caja_sesion', array(
                'caja_sesion_id' => $sesion_id,
                'user_open' => (int)$user_id
            ))->row();
        } else {
            $sesion = $this->get_caja_abierta($branch_id, $user_id);
        }
        if (!$sesion) {
            return false;
        }

        $amount = floatval($amount);
        if ($amount <= 0 && $categoria !== 'apertura') {
            return false;
        }

        $mov = array(
            'caja_sesion_id' => $sesion->caja_sesion_id,
            'branch_id' => $branch_id,
            'user_id' => $this->session->userdata('login_user_id'),
            'tipo' => $tipo,
            'categoria' => $categoria,
            'metodo' => $metodo ? $metodo : 'Efectivo',
            'amount' => $amount,
            'referencia' => $referencia,
            'detalle' => $detalle,
            'created_at' => date('Y-m-d H:i:s')
        );
        $this->db->insert('caja_movimiento', $mov);
        return $this->db->insert_id();
    }

    function get_movimientos_caja($sesion_id)
    {
        $this->ensure_caja_tables();
        return $this->db->order_by('caja_movimiento_id', 'ASC')
            ->get_where('caja_movimiento', array('caja_sesion_id' => (int)$sesion_id))
            ->result_array();
    }

    function get_resumen_caja_sesion($sesion = null)
    {
        if (!$sesion) {
            $sesion = $this->get_caja_abierta();
        }
        $empty = array(
            'apertura' => 0,
            'venta_efectivo' => 0,
            'abono_credito' => 0,
            'venta_tarjeta' => 0,
            'venta_transferencia' => 0,
            'gasto' => 0,
            'compra' => 0,
            'ingresos_efectivo' => 0,
            'egresos_efectivo' => 0,
            'esperado' => 0,
            'movimientos' => array()
        );
        if (!$sesion) {
            return $empty;
        }

        $movimientos = $this->get_movimientos_caja($sesion->caja_sesion_id);
        $res = $empty;
        $res['movimientos'] = $movimientos;
        $res['apertura'] = floatval($sesion->monto_apertura);

        foreach ($movimientos as $mov) {
            $amount = floatval($mov['amount']);
            $cat = $mov['categoria'];
            if (isset($res[$cat]) && $cat !== 'apertura') {
                $res[$cat] += $amount;
            }
            if ($mov['tipo'] === 'ingreso' && $cat !== 'apertura' && strcasecmp($mov['metodo'], 'Efectivo') === 0) {
                $res['ingresos_efectivo'] += $amount;
            }
            if ($mov['tipo'] === 'egreso' && strcasecmp($mov['metodo'], 'Efectivo') === 0) {
                $res['egresos_efectivo'] += $amount;
            }
        }

        $res['esperado'] = $res['apertura'] + $res['ingresos_efectivo'] - $res['egresos_efectivo'];
        return $res;
    }

    function cerrar_caja()
    {
        $this->ensure_caja_tables();
        $branch_id = $this->session->userdata('branch_id');
        $user_id = $this->session->userdata('login_user_id');
        $sesion = $this->get_caja_abierta($branch_id, $user_id);
        if (!$sesion) {
            return false;
        }

        $resumen = $this->get_resumen_caja_sesion($sesion);
        $monto_cierre = floatval($this->input->post('ver_caja'));
        $caja_nueva = $this->input->post('caja_nueva');
        $esperado = ($caja_nueva !== null && $caja_nueva !== '')
            ? floatval($caja_nueva)
            : floatval($resumen['esperado']);
        $diferencia = abs($monto_cierre - $esperado);
        $notes = trim((string)$this->input->post('notes'));

        $upd = array(
            'user_close' => $this->session->userdata('login_user_id'),
            'closed_at' => date('Y-m-d H:i:s'),
            'monto_esperado' => $esperado,
            'monto_cierre' => $monto_cierre,
            'diferencia' => $diferencia,
            'status' => 0,
            'notes_close' => $notes
        );
        $this->db->where('caja_sesion_id', $sesion->caja_sesion_id);
        $this->db->update('caja_sesion', $upd);

        // Compatibilidad con historial de cortes existente
        $hist = array(
            'caja_sesion_id' => (int)$sesion->caja_sesion_id,
            'user_id' => $this->session->userdata('login_user_id'),
            'branch_id' => $branch_id,
            'date_close' => date('Y-m-d'),
            'time_close' => date('H:i:s'),
            'amount_initial' => floatval($sesion->monto_apertura),
            'amount_final' => $esperado,
            'difference_cash' => $diferencia,
            'difference_day' => floatval($resumen['ingresos_efectivo'] - $resumen['egresos_efectivo']),
            'notes' => $notes
        );
        $this->db->insert('cash_history', $hist);

        $caja_actual = floatval($this->input->post('caja_actual'));
        $data2 = array('current_balance' => ($caja_actual + $esperado) - $diferencia);
        $this->db->where('bank_id', '0');
        $this->db->where('branch_id', $branch_id);
        $this->db->update('account_bank', $data2);

        $message = 'Ha cerrado la caja. Esperado: '.$esperado.' Contado: '.$monto_cierre.' Diferencia: '.$diferencia;
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/historial_cortes/'), 'ver_cortes', 'Corte_caja');
        return true;
    }

    /**
     * Resuelve la sesión de caja asociada a un registro de cash_history.
     */
    function resolve_caja_sesion_for_corte($corte)
    {
        $this->ensure_caja_tables();
        if (!$corte) return null;

        if (!empty($corte->caja_sesion_id) || (is_array($corte) && !empty($corte['caja_sesion_id']))) {
            $sid = is_array($corte) ? (int)$corte['caja_sesion_id'] : (int)$corte->caja_sesion_id;
            $sesion = $this->db->get_where('caja_sesion', array('caja_sesion_id' => $sid))->row();
            if ($sesion) return $sesion;
        }

        $user_id = is_array($corte) ? (int)$corte['user_id'] : (int)$corte->user_id;
        $branch_id = is_array($corte) ? (int)$corte['branch_id'] : (int)$corte->branch_id;
        $date_close = is_array($corte) ? $corte['date_close'] : $corte->date_close;
        $time_close = is_array($corte) ? $corte['time_close'] : $corte->time_close;
        $close_dt = trim($date_close.' '.$time_close);

        // Buscar sesión cerrada del mismo usuario/sucursal el mismo día
        $sesion = $this->db->query(
            "SELECT * FROM caja_sesion
             WHERE branch_id = ? AND user_open = ? AND status = 0
             AND DATE(closed_at) = DATE(?)
             ORDER BY ABS(TIMESTAMPDIFF(SECOND, closed_at, ?)) ASC
             LIMIT 1",
            array($branch_id, $user_id, $date_close, $close_dt)
        )->row();
        return $sesion ? $sesion : null;
    }

    /**
     * Detalle completo de un corte de caja para historial.
     */
    function get_detalle_corte_caja($cash_history_id)
    {
        $this->ensure_caja_tables();
        $corte = $this->db->get_where('cash_history', array('id' => (int)$cash_history_id))->row();
        if (!$corte) return false;

        $sesion = $this->resolve_caja_sesion_for_corte($corte);
        if ($sesion && !empty($sesion->opened_at) && !empty($sesion->closed_at)) {
            $from = $sesion->opened_at;
            $to = $sesion->closed_at;
        } else {
            $from = $corte->date_close.' 00:00:00';
            $to = $corte->date_close.' '.( !empty($corte->time_close) ? $corte->time_close : '23:59:59');
        }

        $branch_id = (int)$corte->branch_id;
        $user_id = (int)$corte->user_id;

        // Ventas del periodo (por responsable y sucursal)
        $ventas = $this->db->query(
            "SELECT * FROM sales
             WHERE branch_id = ?
             AND responsable = ?
             AND status = 1
             AND CONCAT(date, ' ', IFNULL(time,'00:00:00')) >= ?
             AND CONCAT(date, ' ', IFNULL(time,'00:00:00')) <= ?
             ORDER BY date ASC, time ASC, sales_id ASC",
            array($branch_id, $user_id, $from, $to)
        )->result_array();

        $ventas_todas = array();
        $ventas_fel = array();
        $ventas_sin_fel = array();
        $ventas_anuladas = array();
        $ventas_cobradas = array();
        $ventas_credito = array();

        foreach ($ventas as $v) {
            $ventas_todas[] = $v;
            $fel = isset($v['FEL']) ? (int)$v['FEL'] : 0;
            $estado = (int)$v['estado'];
            $credito = (int)$v['credito'];

            if ($estado === 3) {
                $ventas_anuladas[] = $v;
                continue;
            }
            if ($fel === 1) $ventas_fel[] = $v;
            else $ventas_sin_fel[] = $v;

            if ($credito === 1 || $estado === 1) {
                $ventas_credito[] = $v;
            }
            if ($estado === 2) {
                $ventas_cobradas[] = $v;
            }
        }

        // Cobros de crédito de ventas (pagos) en el periodo
        $cobros = $this->db->query(
            "SELECT cd.*, s.code AS sale_code, s.name AS client_name, s.total AS sale_total
             FROM credit_details cd
             INNER JOIN sales s ON s.sales_id = cd.sales_id
             WHERE cd.status = 1
             AND s.branch_id = ?
             AND cd.datetime >= ?
             AND cd.datetime <= ?
             AND (cd.responsable_id = ? OR s.responsable = ?)
             ORDER BY cd.datetime ASC",
            array($branch_id, $from, $to, $user_id, $user_id)
        )->result_array();

        // Gastos (egresos) del periodo
        $gastos = $this->db->query(
            "SELECT * FROM expense
             WHERE status = 1
             AND branch_id = ?
             AND (table_reference IS NULL OR table_reference = '' OR table_reference != 'shopping')
             AND (
                (datetime IS NOT NULL AND datetime != '' AND datetime >= ? AND datetime <= ?)
                OR ((datetime IS NULL OR datetime = '') AND DATE(date) >= DATE(?) AND DATE(date) <= DATE(?))
             )
             ORDER BY date ASC, expense_id ASC",
            array($branch_id, $from, $to, $from, $to)
        )->result_array();

        // Compras completadas en el periodo (misma sucursal)
        $compras = $this->db->query(
            "SELECT * FROM shopping
             WHERE status = 1
             AND branch_id = ?
             AND type = 1
             AND DATE(date) >= DATE(?)
             AND DATE(date) <= DATE(?)
             ORDER BY date ASC, shopping_id ASC",
            array($branch_id, $from, $to)
        )->result_array();

        // Si hay sesión, también tomar movimientos de caja para compras/gastos referenciados
        $movimientos = array();
        if ($sesion) {
            $movimientos = $this->get_movimientos_caja($sesion->caja_sesion_id);
        }

        $sum = function ($rows, $field = 'total') {
            $t = 0;
            foreach ($rows as $r) {
                $t += isset($r[$field]) ? floatval($r[$field]) : 0;
            }
            return $t;
        };

        return array(
            'corte' => $corte,
            'sesion' => $sesion,
            'from' => $from,
            'to' => $to,
            'ventas' => $ventas_todas,
            'ventas_fel' => $ventas_fel,
            'ventas_sin_fel' => $ventas_sin_fel,
            'ventas_anuladas' => $ventas_anuladas,
            'ventas_cobradas' => $ventas_cobradas,
            'ventas_credito' => $ventas_credito,
            'cobros_credito' => $cobros,
            'gastos' => $gastos,
            'compras' => $compras,
            'movimientos' => $movimientos,
            'totales' => array(
                'ventas' => $sum($ventas_todas),
                'fel' => $sum($ventas_fel),
                'sin_fel' => $sum($ventas_sin_fel),
                'anuladas' => $sum($ventas_anuladas),
                'cobradas' => $sum($ventas_cobradas),
                'credito' => $sum($ventas_credito),
                'cobros' => $sum($cobros, 'amount'),
                'gastos' => $sum($gastos, 'amount'),
                'compras' => $sum($compras)
            )
        );
    }

    function create_box_cut()
    {
        // Nuevo flujo: cierre de sesión de caja
        if ($this->get_caja_abierta()) {
            return $this->cerrar_caja();
        }

        // Fallback legado (sin sesión abierta)
        $data['user_id']          = $this->session->userdata('login_user_id');
        $data['branch_id']        = $this->session->userdata('branch_id');
        $data['date_close']       = date('Y-m-d');
        $data['time_close']       = date('H:i:s');
        $data['amount_initial']   = $this->input->post('caja_actual');
        $amount_initial   = $this->input->post('caja_actual');
        $data['amount_final']     = $this->input->post('caja_nueva');
        $amount_final     = $this->input->post('caja_nueva');
        $data['difference_cash']  = $this->input->post('diferencia_cash');
        $difference_cash  = $this->input->post('diferencia_cash');
        $data['difference_day']   = $this->input->post('diferencia_day');
        $data['notes']            = trim($this->input->post('notes'));
        $this->db->insert('cash_history', $data);
        
        $data2['current_balance']     = ($amount_initial + $amount_final)-$difference_cash ;
        $this->db->where('bank_id','0');
        $this->db->where('branch_id',$this->session->userdata('branch_id'));
        $this->db->update('account_bank', $data2);
        
        $message = 'Ha registrado el corte de caja del día de hoy: '.date('Y-m-d');
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/historial_cortes/'), 'ver_cortes', 'Corte_caja');
    }
    
    function create_box_cut_date()
    {
        $data['user_id']          = $this->session->userdata('login_user_id');
        $data['branch_id']        = $this->session->userdata('branch_id');
        $data['date_close']       = $this->input->post('date');
        $data['time_close']       = date('H:i:s');
        $data['amount_initial']   = $this->input->post('caja_actual');
        $amount_initial   = $this->input->post('caja_actual');
        $data['amount_final']     = $this->input->post('caja_nueva');
        $amount_final     = $this->input->post('caja_nueva');
        $data['difference_cash']  = $this->input->post('diferencia_cash');
        $difference_cash  = $this->input->post('diferencia_cash');
        $data['difference_day']   = $this->input->post('diferencia_day');
        $data['notes']            = trim($this->input->post('notes'));
        $this->db->insert('cash_history', $data);
        
        $data2['current_balance']     = ($amount_initial + $amount_final)-$difference_cash ;
        $this->db->where('bank_id','0');
        $this->db->where('branch_id',$this->session->userdata('branch_id'));
        $this->db->update('account_bank', $data2);
        
        $message = 'Ha registrado el corte de caja del día de hoy: '.date('Y-m-d');
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/historial_cortes/'), 'ver_cortes', 'Corte_caja');
    }
    
    function get_vencimiento($product_id, $branch_id = '')
    {
        if ($branch_id == '') {
            $this->db->select('expiration');
            $this->db->where('products_id',$product_id);
            $this->db->group_start();
            $this->db->where('type',1);
            $this->db->or_where('type',2);
            $this->db->group_end();
            $this->db->where('status',1);
            $this->db->order_by('product_details_id', 'DESC');
            $this->db->limit(1);
            return $this->db->get_where('product_details', array('expiration !='=>'0000-00-00'))->row()->expiration;
        }
        else {
            $this->db->select('expiration');
            $this->db->where('products_id',$product_id);
            $this->db->where('branch_id',$branch_id);
            $this->db->group_start();
            $this->db->where('type',1);
            $this->db->or_where('type',2);
            $this->db->group_end();
            $this->db->where('status',1);
            $this->db->order_by('product_details_id', 'DESC');
            $this->db->limit(1);
            return $this->db->get_where('product_details', array('expiration !='=>'0000-00-00'))->row()->expiration;
        }
    }
    
    function codigos_update()
    {
        $entries = sizeof($this->input->post('admin_id'));
        $_id =$this->input->post('admin_id');
        
        for($i = 0; $i < $entries; $i++) {
            
            log_message('error', $_id[$i]);
            
            $data['code_authorization'] = $this->input->post('code_authorization'.$_id[$i]);
            $data['anulacion']          = $this->input->post('anulacion'.$_id[$i]);
            $data['descuentos']         = $this->input->post('descuentos'.$_id[$i]);
            $data['compras']            = $this->input->post('compras'.$_id[$i]);
            $data['cambios']            = $this->input->post('cambios'.$_id[$i]);
            $data['cierre']             = $this->input->post('cierre'.$_id[$i]);
            $data['configuracion']      = $this->input->post('configuracion'.$_id[$i]);
            $data['eliminar_pagos']     = $this->input->post('eliminar_pagos'.$_id[$i]);
        
            $this->db->where('admin_id', $_id[$i]);
            $this->db->update('admin', $data);

            $message = 'Ha actualizado códigos de autorización.';
            $this->insert_binnacle($message);
            $this->insert_notification($message, base64_encode('admin/codigos/'), 'codigos', 'Códigos', $_id[$i]);
        }

        $message = 'Ha actualizado códigos de autorización.';
        $this->insert_binnacle($message);
        $this->insert_notification($message, base64_encode('admin/codigos/'), 'codigos', 'Códigos');
    }

    public function bulkProducts()
    {
        $path   = $_FILES["prod"]["tmp_name"];
        $object = PHPExcel_IOFactory::load($path);
        foreach($object->getWorksheetIterator() as $worksheet)
        {
           $highestRow = $worksheet->getHighestRow();
           $highestColumn = $worksheet->getHighestColumn();
           for($row=2; $row <= $highestRow; $row++)
           {                     
                $data['code']    =  $worksheet->getCellByColumnAndRow(0, $row)->getValue();
                $data['name']     =  $worksheet->getCellByColumnAndRow(1, $row)->getValue();
                $data['category']         =  $worksheet->getCellByColumnAndRow(2, $row)->getValue();
                $data['provider']         =  $worksheet->getCellByColumnAndRow(3, $row)->getValue();
                $data['mark']         =  $worksheet->getCellByColumnAndRow(4, $row)->getValue();
                $data['stock_bodega']           =  $worksheet->getCellByColumnAndRow(5, $row)->getValue();
                $data['cost']      =  $worksheet->getCellByColumnAndRow(6, $row)->getValue();
                $data['precio_mayorista']      =  $worksheet->getCellByColumnAndRow(7, $row)->getValue();
                $data['price']       =  $worksheet->getCellByColumnAndRow(8, $row)->getValue();
                $data['status']       =1;
                //$data['since']         =  $this->crud->getDateFormat();
                if($data['name'] != "")
                {
                    $this->db->insert('products',$data);
                    $products_id = $this->db->insert_id();
                    $data2['products_id']   =   $products_id;
                    $data2['user_id']    =   1;
                    $data2['type']      =   1;
                    $data2['branch_id']      =   0;
                    $data2['amount']      =  $data['stock_bodega'];
                    $data2['provider']      =  $data['provider'];
                    $data2['price']      =  $data['price'];
                    $data2['cost']      =  $data['cost'];
                    $data2['status']      =  1;
                    $data2['estado']      =  1;
                    $data2['date']      =  date('Y/m/d');

                    $this->db->insert('product_details' , $data2);
                }
           }
        }
    }
    
    
    public function get_stock_compare($cant)
    {
        if($cant != '')
        {
            $ex = explode('|',$cant);
            
            $ex[0];
            $ex[1];
            $producto = $this->db->get_where('products',array('products_id'=>$ex[1]))->row();
                // Ventas despachan desde bodega (branch_id = 0)
                if($producto->presentation == 'Caja'){
                    $total = $this->crud_model->get_stock($producto->id_prod_matriz, 0);
                    $stock_inventory = ($producto->cnt_prod_matriz > 0) ? ($total/$producto->cnt_prod_matriz) : 0;
                }else{
                    $stock_inventory  = $this->crud_model->get_stock($ex[1], 0);
                }
           if ($ex[0] <= $stock_inventory) 
           {
               return 'success'; 
           }
           else
           {
                return $ex[1]; 
           }
        }
        else
        {
           return '0'; 
        }
    }
    
    function get_marks_branch() {
        $branch_id = $this->session->userdata('branch_id');
        return $this->db->order_by('name', 'ASC')->get_where('mark', array('branch_id'=>$branch_id, "status"=>1));
    }

    function update_iva_details() {
        log_message("error", "Iva--------------------------------------------------");
        $prods = $this->db->get_where('products', array('status'=>1))->result_array();
        foreach($prods as $pd) {
            $iva = 0; log_message("error", "Prod ID: ".$pd['products_id'].", IVA: ".$pd['iva']);
            if (!$pd['iva']) $iva = 0;
            else $iva = 1;
            $data['iva'] = $iva;
            $this->db->where('status', 1);
            $this->db->where('products_id', $pd['products_id']);
            $this->db->update('product_details', $data);
        }
    }
    
    function get_sales_product($initial, $final, $products_id = '') {
        $branch_id = $this->session->userdata('branch_id');
        $query = "SELECT date, code, client_id, num_products AS amount, total, my, products FROM sales WHERE DATE(date) >= DATE('$initial') AND DATE(date) <= DATE('$final') AND status = 1 AND branch_id = '$branch_id' AND estado IN (1,2) ORDER BY date DESC";
        if ($products_id != '') $query = "SELECT s.date, s.code, s.client_id, SUM(d.amount) AS amount, SUM(IFNULL((d.price/d.amount),d.cost)) AS price, SUM(d.amount * IFNULL((d.price/d.amount), d.cost)) AS total, s.my, d.products_id, d.products_id_2 FROM sales AS s INNER JOIN product_details AS d ON s.code = d.activity_ref WHERE d.products_id = '$products_id' AND DATE(s.date) >= DATE('$initial') AND DATE(s.date) <= DATE('$final') AND s.status = 1 AND s.branch_id = '$branch_id' AND s.estado IN (1,2) AND d.status = 1 GROUP BY d.activity_ref, d.products_id_2 ORDER BY s.date DESC";
        $data = $this->db->query($query);
        return $data;
    }
    
    function get_totals_sales_products($initial, $final, $products_id = '') {
        $branch_id = $this->session->userdata('branch_id');
        $query = "SELECT COUNT(sales_id) AS contador, SUM(total) AS total, SUM(num_products) AS productos FROM sales WHERE DATE(date) >= DATE('$initial') AND DATE(date) <= DATE('$final') AND status = 1 AND branch_id = '$branch_id' AND estado IN (1,2) ORDER BY date DESC";
        if ($products_id != '') $query = "SELECT COUNT(DISTINCT(d.activity_ref)) AS contador, SUM(d.amount * IFNULL(d.price, d.cost)) AS total, SUM(d.amount) AS productos FROM sales AS s INNER JOIN product_details AS d ON s.code = d.activity_ref WHERE d.products_id = '$products_id' AND DATE(s.date) >= DATE('$initial') AND DATE(s.date) <= DATE('$final') AND s.status = 1 AND s.branch_id = '$branch_id' AND s.estado IN (1,2) AND d.status = 1 ORDER BY s.date DESC";
        $data = $this->db->query($query)->row_array();
        return $data;
    }
    
    function get_sales_mark($initial, $final, $mark_id = '') {
        $branch_id = $this->session->userdata('branch_id');
        $query = "SELECT date, code, client_id, num_products AS amount, total, my, products FROM sales WHERE DATE(date) >= DATE('$initial') AND DATE(date) <= DATE('$final') AND status = 1 AND branch_id = '$branch_id' AND estado IN (1,2) ORDER BY date DESC";
        if ($mark_id != '') $query = "SELECT s.date, s.code, s.client_id, SUM(d.amount) AS amount, SUM(IFNULL((d.price/d.amount),d.cost)) AS price, SUM(d.amount * IFNULL((d.price/d.amount), d.cost)) AS total, s.my, d.products_id, d.products_id_2, p.mark FROM sales AS s INNER JOIN product_details AS d ON s.code = d.activity_ref INNER JOIN products AS p ON d.products_id = p.products_id WHERE p.mark = '$mark_id' AND DATE(s.date) >= DATE('$initial') AND DATE(s.date) <= DATE('$final') AND s.status = 1 AND s.branch_id = '$branch_id' AND s.estado IN (1,2) AND d.status = 1 GROUP BY d.activity_ref, d.products_id_2 ORDER BY s.date DESC";
        $data = $this->db->query($query);
        return $data;
    }
    
    function get_totals_sales_marks($initial, $final, $mark_id = '') {
        $branch_id = $this->session->userdata('branch_id');
        $query = "SELECT COUNT(sales_id) AS contador, SUM(total) AS total, SUM(num_products) AS productos FROM sales WHERE DATE(date) >= DATE('$initial') AND DATE(date) <= DATE('$final') AND status = 1 AND branch_id = '$branch_id' AND estado IN (1,2) ORDER BY date DESC";
        if ($mark_id != '') $query = "SELECT COUNT(DISTINCT(d.activity_ref)) AS contador, SUM(d.amount * IFNULL(d.price, d.cost)) AS total, SUM(d.amount) AS productos FROM sales AS s INNER JOIN product_details AS d ON s.code = d.activity_ref INNER JOIN products AS p ON d.products_id = p.products_id WHERE p.mark = '$mark_id' AND DATE(s.date) >= DATE('$initial') AND DATE(s.date) <= DATE('$final') AND s.status = 1 AND s.branch_id = '$branch_id' AND s.estado IN (1,2) AND d.status = 1 ORDER BY s.date DESC";
        $data = $this->db->query($query)->row_array();
        return $data;
    }
    
    function get_sales_affects($initial, $final) {
        $branch_id = $this->session->userdata('branch_id');
        $query = "SELECT s.date, s.code, s.client_id, SUM(d.amount) AS amount, SUM(IFNULL(d.price,d.cost)) AS price, SUM(d.amount * (IFNULL(d.price, d.cost))/d.amount) AS total, s.my, s.products FROM sales AS s INNER JOIN product_details AS d ON s.code = d.activity_ref WHERE d.iva = 1 AND DATE(s.date) >= DATE('$initial') AND DATE(s.date) <= DATE('$final') AND s.status = 1 AND s.branch_id = '$branch_id' AND s.estado IN (1,2) AND d.status = 1 GROUP BY d.activity_ref ORDER BY s.date DESC";
        $data = $this->db->query($query);
        return $data;
    }
    
    function get_totals_sales_affects($initial, $final) {
        $branch_id = $this->session->userdata('branch_id');
        $query = "SELECT COUNT(DISTINCT(d.activity_ref)) AS contador, SUM(d.amount * (IFNULL(d.price, d.cost))/d.amount) AS total, SUM(d.amount) AS productos FROM sales AS s INNER JOIN product_details AS d ON s.code = d.activity_ref WHERE d.iva = 1 AND DATE(s.date) >= DATE('$initial') AND DATE(s.date) <= DATE('$final') AND s.status = 1 AND s.branch_id = '$branch_id' AND s.estado IN (1,2) AND d.status = 1 ORDER BY s.date DESC";
        $data = $this->db->query($query)->row_array();
        return $data;
    }
    
    function get_sales_exents($initial, $final) {
        $branch_id = $this->session->userdata('branch_id');
        $query = "SELECT s.date, s.code, s.client_id, SUM(d.amount) AS amount, SUM(IFNULL(d.price,d.cost)) AS price, SUM(d.amount * (IFNULL(d.price, d.cost))/d.amount) AS total, s.my, s.products FROM sales AS s INNER JOIN product_details AS d ON s.code = d.activity_ref WHERE (d.iva = 0 OR d.iva IS NULL OR d.iva = '') AND DATE(s.date) >= DATE('$initial') AND DATE(s.date) <= DATE('$final') AND s.status = 1 AND s.branch_id = '$branch_id' AND s.estado IN (1,2) AND d.status = 1 GROUP BY d.activity_ref, d.products_id_2 ORDER BY s.date DESC";
        $data = $this->db->query($query);
        return $data;
    }
    
    function get_totals_sales_exents($initial, $final) {
        $branch_id = $this->session->userdata('branch_id');
        $query = "SELECT COUNT(DISTINCT(d.activity_ref)) AS contador, SUM(d.amount * (IFNULL(d.price, d.cost))/d.amount) AS total, SUM(d.amount) AS productos FROM sales AS s INNER JOIN product_details AS d ON s.code = d.activity_ref WHERE (d.iva = 0 OR d.iva IS NULL OR d.iva = '') AND DATE(s.date) >= DATE('$initial') AND DATE(s.date) <= DATE('$final') AND s.status = 1 AND s.branch_id = '$branch_id' AND s.estado IN (1,2) AND d.status = 1 ORDER BY s.date DESC";
        $data = $this->db->query($query)->row_array();
        return $data;
    }
    
    function get_accounts_receivable($initial, $final, $clients_id = '') {
        $branch_id = $this->session->userdata('branch_id');
        $query = "SELECT s.* FROM sales AS s LEFT JOIN credit_details AS c ON s.sales_id = c.sales_id WHERE DATE(s.date) >= DATE('$initial') AND DATE(s.date) <= DATE('$final') AND s.estado = 1 AND (s.status = 1 OR c.status = 1) GROUP BY s.sales_id ORDER BY s.date DESC";
        if ($clients_id != '') $query = "SELECT s.* FROM sales AS s LEFT JOIN credit_details AS c ON s.sales_id = c.sales_id WHERE s.client_id = '$clients_id' AND DATE(s.date) >= DATE('$initial') AND DATE(s.date) <= DATE('$final') AND s.estado = 1 AND (s.status = 1 OR c.status = 1) GROUP BY s.sales_id ORDER BY s.date DESC";
        $data = $this->db->query($query);
        return $data;
    }
    
    function get_totals_accounts_receivable($initial, $final, $clients_id = '') {
        $branch_id = $this->session->userdata('branch_id');
        $query = "SELECT SUM(s.total) AS total, COUNT(DISTINCT(s.sales_id)) AS contador, SUM(IFNULL(c.amount,0)) AS pagado, (SUM(s.total) - SUM(IFNULL(c.amount,0))) AS pendiente FROM sales AS s LEFT JOIN credit_details AS c ON s.sales_id = c.sales_id WHERE DATE(s.date) >= DATE('$initial') AND DATE(s.date) <= DATE('$final') AND s.estado = 1 AND (s.status = 1 OR c.status = 1) ORDER BY s.date DESC";
        if ($clients_id != '') $query = "SELECT SUM(s.total) AS total, COUNT(DISTINCT(s.sales_id)) AS contador, SUM(IFNULL(c.amount,0)) AS pagado, (SUM(s.total) - SUM(IFNULL(c.amount,0))) AS pendiente FROM sales AS s LEFT JOIN credit_details AS c ON s.sales_id = c.sales_id WHERE s.client_id = '$clients_id' AND DATE(s.date) >= DATE('$initial') AND DATE(s.date) <= DATE('$final') AND s.estado = 1 AND (s.status = 1 OR c.status = 1) ORDER BY s.date DESC";
        $data = $this->db->query($query)->row_array();
        return $data;
    }
    
    function get_accounts_payable($initial, $final, $provider_id = '') {
        $branch_id = $this->session->userdata('branch_id');
        $query = "SELECT s.* FROM shopping AS s LEFT JOIN credit_details AS c ON s.shopping_id = c.sales_id WHERE DATE(s.date) >= DATE('$initial') AND DATE(s.date) <= DATE('$final') AND s.credito = 1 AND (s.status = 1 OR c.status = 1) GROUP BY s.shopping_id ORDER BY s.date DESC";
        if ($provider_id != '') $query = "SELECT s.* FROM shopping AS s LEFT JOIN credit_details AS c ON s.shopping_id = c.sales_id WHERE s.provider = '$provider_id' AND DATE(s.date) >= DATE('$initial') AND DATE(s.date) <= DATE('$final') AND s.credito = 1 AND (s.status = 1 OR c.status = 1) GROUP BY s.shopping_id ORDER BY s.date DESC";
        $data = $this->db->query($query);
        return $data;
    }
    
    function get_totals_accounts_payable($initial, $final, $provider_id = '') {
        $branch_id = $this->session->userdata('branch_id');
        $query = "SELECT SUM(s.total) AS total, COUNT(DISTINCT(s.shopping_id)) AS contador, SUM(IFNULL(c.amount,0)) AS pagado, (SUM(s.total) - SUM(IFNULL(c.amount,0))) AS pendiente FROM shopping AS s LEFT JOIN credit_details AS c ON s.shopping_id = c.sales_id WHERE DATE(s.date) >= DATE('$initial') AND DATE(s.date) <= DATE('$final') AND s.credito = 1 AND (s.status = 1 OR c.status = 1) ORDER BY s.date DESC";
        if ($provider_id != '') $query = "SELECT SUM(s.total) AS total, COUNT(DISTINCT(s.shopping_id)) AS contador, SUM(IFNULL(c.amount,0)) AS pagado, (SUM(s.total) - SUM(IFNULL(c.amount,0))) AS pendiente FROM shopping AS s LEFT JOIN credit_details AS c ON s.shopping_id = c.sales_id WHERE s.provider = '$provider_id' AND DATE(s.date) >= DATE('$initial') AND DATE(s.date) <= DATE('$final') AND s.credito = 1 AND (s.status = 1 OR c.status = 1) ORDER BY s.date DESC";
        $data = $this->db->query($query)->row_array();
        return $data;
    }
    
    function get_sales_seller($initial, $final, $vendedor_id = '') {
        $branch_id = $this->session->userdata('branch_id');
        $query = "SELECT * FROM sales WHERE DATE(date) >= DATE('$initial') AND DATE(date) <= DATE('$final') AND status = 1 AND branch_id = '$branch_id' AND estado IN (1,2) ORDER BY date DESC";
        if ($vendedor_id != '') $query = "SELECT * FROM sales WHERE DATE(date) >= DATE('$initial') AND DATE(date) <= DATE('$final') AND status = 1 AND branch_id = '$branch_id' AND (responsable = '$vendedor_id' OR user_sale = '$vendedor_id') AND estado IN (1,2) ORDER BY date DESC";
        $data = $this->db->query($query);
        return $data;
    }
    
    function get_totals_sales_seller($initial, $final, $vendedor_id = '') {
        log_message('error','vendedor_id: '.$vendedor_id);
        $branch_id = $this->session->userdata('branch_id');
        $query = "SELECT COUNT(sales_id) AS contador, SUM(total) AS total, SUM(num_products) AS productos FROM sales WHERE DATE(date) >= DATE('$initial') AND DATE(date) <= DATE('$final') AND status = 1 AND branch_id = '$branch_id' AND estado IN (1,2) ORDER BY date DESC";
        if ($vendedor_id != '') $query = "SELECT COUNT(sales_id) AS contador, SUM(total) AS total, SUM(num_products) AS productos FROM sales WHERE DATE(date) >= DATE('$initial') AND DATE(date) <= DATE('$final') AND status = 1 AND branch_id = '$branch_id' AND (responsable = '$vendedor_id') AND estado IN (1,2) ORDER BY date DESC";
        $data = $this->db->query($query)->row_array();
        return $data;
    }

    function get_totals_clients_user($initial, $final) {
        $branch_id = $this->session->userdata('branch_id');
        $query = "SELECT COUNT(client_id) AS contador FROM client WHERE DATE(date) >= DATE('$initial') AND DATE(date) <= DATE('$final') AND status = 1 AND branch_id = '$branch_id'";
        $data = $this->db->query($query)->row_array();
        return $data;
    }
    
    function get_products_traslado($id) {
        return $this->db->query("SELECT *, SUM(amount) AS total FROM product_details WHERE id_traslado = '$id' AND estado != 0 AND type != 0 GROUP BY products_id");
    }
    
    function echo_stock_lote($lote_id){
        echo $this->get_stock_lote($lote_id);
    }
    
    function get_stock_lote($lote_id) {
        $stock = $this->db->get_where('lotes', array('lote_id'=>$lote_id))->row()->existencia;
        return $stock;
    }
    
    function fixedDetailsCostProds() {
        log_message("error", "--------------------------------------------------------");
        $info = $this->db->query("SELECT d.*, p.cnt_prod_matriz FROM product_details AS d INNER JOIN products AS p ON d.products_id_2 = p.products_id WHERE d.type = 0 AND d.status = 1 AND d.description = 'Venta' AND d.products_id_2 > 0")->result_array();
        foreach($info as $dt) {
            $cost = $dt['cost'];
            log_message("error", "Product_details_id: ".$dt['product_details_id'].'--------');
            log_message("error", "Cost: $cost");
            log_message("error", "Cnt_prod_matriz: ".$dt['cnt_prod_matriz']);
            if ($dt['cnt_prod_matriz'] > 0) $cost = $dt['cost'] / $dt['cnt_prod_matriz'];
            log_message("error", "Cost: $cost");
            $data['cost'] = $cost;
            $this->db->where('product_details_id', $dt['product_details_id']);
            $this->db->update('product_details', $data);
            
        }
    }
    
    function fixedDetailsCostTransferProds() {
        log_message("error", "--------------------------------------------------------");
        $info = $this->db->query("SELECT d.*, p.cnt_prod_matriz FROM product_details AS d INNER JOIN products AS p ON d.products_id_2 = p.products_id WHERE d.status = 1 AND d.description LIKE 'Traslado%' AND d.products_id_2 > 0 AND DATE(d.date) < DATE(NOW())")->result_array();
        foreach($info as $dt) {
            $cost = $dt['cost'];
            log_message("error", "Product_details_id: ".$dt['product_details_id'].'--------');
            log_message("error", "Cost: $cost");
            log_message("error", "Cnt_prod_matriz: ".$dt['cnt_prod_matriz']);
            if ($dt['cnt_prod_matriz'] > 0) $cost = $dt['cost'] / $dt['cnt_prod_matriz'];
            log_message("error", "Cost: $cost");
            $data['cost'] = $cost;
            $this->db->where('product_details_id', $dt['product_details_id']);
            $this->db->update('product_details', $data);
            
        }
    }
    function fixedProductLotes() {
        // $branch_id = $this->session->userdata('branch_id');
        $branch_id = 0;
        echo "Branch ID: $branch_id.<br>"; $contador = 0;
        $prods = $this->db->get_where('products', array('status'=>1, 'presentation'=>'Unidad'))->result_array();
        foreach($prods as $pd) {
            $stock = $this->get_stock($pd['products_id'], $branch_id);
            $lotes = $this->db->query("SELECT SUM(existencia) AS total FROM lotes WHERE id_producto = '".$pd['products_id']."' AND status = 1 AND branch_id = '$branch_id'")->row()->total;
            if ($stock != $lotes) {
                echo "Producto: ------------------------------------------<br>";
                echo "ID: ".$pd['products_id'].", Nombre: ".$pd['name']."<br>";
                echo "Stock: $stock, Lotes: $lotes.<br>";
                if ($stock > $lotes) {
                    echo "Falta stock.<br>";
                    $diferencia = $stock - $lotes;
                    echo "Diferencia: $diferencia.<br>";
                    $desc = $this->db->order_by("lote_id", "DESC")->get_where("lotes", array('id_producto'=>$pd['products_id'], 'status'=>1, 'branch_id'=>$branch_id))->result_array();
                    foreach($desc as $lt) {
                        $dataL = array();
                        echo "Lote: ".$lt['code'].", cantidad: ".$lt['cantidad'].", existencia: ".$lt['existencia']."<br>";
                        if ($lt['cantidad'] == 0) {
                            $lt['cantidad'] = $diferencia - $lt['existencia'];
                            $dataL['cantidad'] = $lt['cantidad'] - $lt['existencia'];
                        }
                        $faltante = $lt['cantidad'] - $lt['existencia'];
                        echo "Faltante: $faltante.<br>";
                        if ($faltante > 0 && $diferencia > 0) {
                            if ($diferencia <= $faltante) {
                                $existencia = $lt['existencia'] + $diferencia;
                                echo "Nueva existencia: $existencia.<br>";
                                if ($existencia < 0) $existencia = 0;
                                $diferencia -= $diferencia;
                                $faltante = 0;
                                echo "Nueva existencia: $existencia, Diferencia: $diferencia.<br>";
                                /* $dataL['existencia'] = $existencia;
                                $this->db->where('lote_id', $lt['lote_id']);
                                $this->db->update('lotes', $dataL); */
                            } else {
                                if ($diferencia > $lt['cantidad']) {
                                    if ($lt['cantidad'] == 0) {
                                        $lt['cantidad'] = $faltante;
                                        $dataL['cantidad'] = $faltante;
                                    }
                                    $existencia = $lt['cantidad'];
                                    $diferencia -= $faltante;
                                    $faltante = 0;
                                    echo "Nueva existencia: $existencia, Diferencia: $diferencia.<br>";
                                    /* $dataL['existencia'] = $existencia;
                                    $this->db->where('lote_id', $lt['lote_id']);
                                    $this->db->update('lotes', $dataL); */
                                } else {
                                    if ($diferencia > $faltante) {
                                        if ($faltante > $lt['cantidad']) {
                                            $existencia = $lt['cantidad'];
                                            $diferencia -= $faltante;
                                            $faltante = 0;
                                            echo "Nueva existencia: $existencia, Diferencia: $diferencia.<br>";
                                            /* $dataL['existencia'] = $existencia;
                                            $this->db->where('lote_id', $lt['lote_id']);
                                            $this->db->update('lotes', $dataL); */
                                        } else {
                                            $existencia = $lt['existencia'] + $faltante;
                                            $diferencia -= $faltante;
                                            $faltante = 0;
                                            echo "Nueva existencia: $existencia, Diferencia: $diferencia.<br>";
                                            /* $dataL['existencia'] = $existencia;
                                            $this->db->where('lote_id', $lt['lote_id']);
                                            $this->db->update('lotes', $dataL); */
                                        }
                                    } else {
                                        $existencia = $lt['existencia'] + $diferencia;
                                        $diferencia -= $diferencia;
                                        $faltante = 0;
                                        echo "Nueva existencia: $existencia, Diferencia: $diferencia.<br>";
                                        /* $dataL['existencia'] = $existencia;
                                        $this->db->where('lote_id', $lt['lote_id']);
                                        $this->db->update('lotes', $dataL); */
                                    }
                                }
                            }
                        }
                    }
                } else {
                    echo "Sobra stock.<br>";
                    $diferencia = $lotes - $stock;
                    echo "Diferencia: $diferencia.<br>";
                    $asc = $this->db->order_by("lote_id", "ASC")->get_where("lotes", array('id_producto'=>$pd['products_id'], 'status'=>1, 'existencia >'=>0, 'branch_id'=>$branch_id))->result_array();
                    foreach($asc as $lt) {
                        $dataL = array();
                        echo "Lote: ".$lt['code'].", cantidad: ".$lt['cantidad'].", existencia: ".$lt['existencia']."<br>";
                        if ($diferencia > 0) {
                            if ($diferencia <= $lt['existencia']) {
                                $existencia = $lt['existencia'] - $diferencia;
                                $diferencia -= $diferencia;
                                echo "Nueva existencia: $existencia, Diferencia: $diferencia.<br>";
                                /* $dataL['existencia'] = $existencia;
                                $this->db->where('lote_id', $lt['lote_id']);
                                $this->db->update('lotes', $dataL); */
                            } else {
                                $existencia = 0;
                                $diferencia -= $lt['existencia'];
                                echo "Nueva existencia: $existencia, Diferencia: $diferencia.<br>";
                                /* $dataL['existencia'] = $existencia;
                                $this->db->where('lote_id', $lt['lote_id']);
                                $this->db->update('lotes', $dataL); */
                            }
                        }
                    }
                }
                $contador++;
                echo "<br>";
            }
        }
        echo "Contador: $contador";
    }
    
    function lotes_factura(){
        return $data = $this->db->query("SELECT * FROM `lotes` WHERE chk_factura = 1 and fecha <= '2024-05-15' AND existencia <> 0; ")->result_array();    
    }
    
    public function downloadExcelProductFactura()
    {
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->setActiveSheetIndex(0);
        $objPHPExcel->getActiveSheet()->setCellValue('A1', 'ID');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Nombre');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Cantidad');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Costo');
        $objPHPExcel->getActiveSheet()->setCellValue('E1', 'Precio');
        
        foreach(range('A','D') as $columnID) {
            $objPHPExcel->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);
        }

        $a = 2; $b =2; $c =2; $d =2;$e =2;

        $query = $this->lotes_factura();
        $total = 0;
        foreach($query as $rw)
        {
            $prod = $this->db->get_where('products',array('products_id'=>$rw['id_producto']))->row();
            $objPHPExcel->getActiveSheet()->setCellValue('A'.$a++, $prod->products_id);
            $objPHPExcel->getActiveSheet()->setCellValue('B'.$b++, $prod->name);
            $objPHPExcel->getActiveSheet()->setCellValue('C'.$c++, $rw['existencia']);
            $objPHPExcel->getActiveSheet()->setCellValue('D'.$d++, $prod->cost);
            $objPHPExcel->getActiveSheet()->setCellValue('E'.$e++, $prod->price);
        }
       
        $objPHPExcel->getActiveSheet()->setTitle('Productos con factura');
    
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="productos_con_factura'.date('d-m-y:h:i:s').'.xlsx"');
        header("Content-Transfer-Encoding: binary ");
        $objWriter = new PHPExcel_Writer_Excel2007($objPHPExcel); 
        $objWriter->setOffice2003Compatibility(true);
        $objWriter->save('php://output');
    }
    
    function total_compras(){
        $date = date('Y-m-d');
        $query = "SELECT SUM(amount) AS total FROM expense WHERE status = 1 and DATE(date) = ('$date') AND origin = 0 ";
        //log_message('error','query: '.$query);
        $data = $this->db->query($query)->row()->total;
        //log_message('error','data: '.$data);
        return $data;
    }
    
    function total_compras_date($date){
        //$date = date('Y-m-d');
        $query = "SELECT SUM(amount) AS total FROM expense WHERE status = 1 and DATE(date) = ('$date') AND origin = 0 ";
        //log_message('error','query: '.$query);
        $data = $this->db->query($query)->row()->total;
        //log_message('error','data: '.$data);
        return $data;
    }
    
    function total_compras_creditos($date){        
        $query = "SELECT SUM(amount) AS total FROM credit_details WHERE status = 1 and DATE(date) = ('$date') AND account_bank_id = 23 AND type = 1 ";        
        $data = $this->db->query($query)->row()->total;        
        return $data;
    }
    
    function getInfo($tipo) {
        return $this->db->get_where('settings', array('type' => $tipo))->row()->description;
    }  

    function get_shopping_info_provider($code) {
        $shopping =  $this->db->get_where('shopping', array('code' => $code))->row();
        return $this->get_provider_name($shopping->provider);
    }

    function get_provider_name($id) {
        return $this->db->get_where('provider', array('provider_id' => $id))->row()->name;
    }

}
