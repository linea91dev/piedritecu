<?php $moneda = $this->crud_model->get_info("moneda"); $regimen = $this->crud_model->get_info("regimen");
    $rol = $this->db->get_where('admin',array('admin_id'=>$this->session->userdata('login_user_id')))->row()->job;?>
<style>
.client-my {
    display: none;
}
.client-farma {
    display: none;
}
.client-ferretero {
    display: none;
}

.resultado td:hover {
    background: #8950fc2b;
}

</style>
<div class="container-fluid">
    <form class="form" action="<?php echo base_url().'admin/ventas/create/'.$code;?>" method="POST" enctype="multipart/form-data" id="sale_form" name='sale_form' novalidate>
        <div class="row">
            <div class="col-sm-12">
                <div class="alert alert-warning">
                    Para comenzar, ingresa el nombre del producto en el buscador ubicado en la parte inferior y luego
                    presiona la tecla <b>ENTER</b> para iniciar la búsqueda.
                </div>
                <div class="card card-custom">

                    <div class="card-body">

                        <div class="row">
                            <div class="col-lg-12 col-xxl-12">
                                <span style='float:right'>Código de orden: <b><?php echo $code ;?></b></span>
                            </div>

                            <div class="col-lg-12 col-xxl-12">
                                <div class="row">
                                    <div class="col-sm-12">
                                        <h5> <b> Producto: </b></h5>
                                        <div class=" spinner-success spinner-left" id='spinnerPr'>
                                            <input type="text" autocomplete="off" class='form-control' id='name_pr' placeholder='Ingrese nombre, código o código alterno' onchange="search()" autofocus value='<?php echo $this->db->get_where('products', array('products_id'=>$pro))->row()->name;?>'>
                                        </div>
                                        <br>
                                    </div>
                                </div>
                                <div class="table-responsive">
                                    <table class="table table-padded">
                                        <tbody id="resultado" class="mostly-customized-scrollbars col-sm-12 resultado" style="background-color: #fcfcfc; margin-bottom: 0px !important;">
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <br>
            </div>
            <div class="col-sm-12" id="list_products" style="display:none">
                <div class="card ">
                    <div class="card-body">
                        <h3 class="card-label text-info">Productos</h3>
                        <div class="table-responsive">
                            <table class="table table-padded">
                                <thead>
                                    <tr>
                                        <th>Producto</th>
                                        <th>Cantidad</th>
                                        <th class="client-mn">Precio</th>
                                        <th class="client-farma">Precio Farmacia</th>
                                        <th class="client-ferretero">Precio Ferretero</th>
                                        <th class="client-my">Precio Mayoristas</th>
                                        <th>Flete</th>
                                        <th>Descuento <small>(%)</small></th>
                                        <th class="client-mn">Subtotal</th>
                                        <th class="client-farma">Subtotal farmacia</th>
                                        <th class="client-ferretero">Subtotal ferretero</th>
                                        <th class="client-my">Subtotal Mayoristas</th>
                                        <th>-</th>
                                    </tr>
                                </thead>
                                <tbody id='products'>
                                </tbody>
                            </table>
                        </div>
                        <div class="col-md-12">
                            <div class="bg-primary rounded d-flex  justify-content-between text-white position-relative ml-auto p-7">
                                <div class="position-absolute opacity-30 top-0 right-0">
                                    <span class="svg-icon svg-icon-2x svg-logo-white svg-icon-flip">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="176" height="165" viewBox="0 0 176 165" fill="none">
                                            <g clip-path="url(#clip0)">
                                                <path d="M-10.001 135.168C-10.001 151.643 3.87924 165.001 20.9985 165.001C38.1196 165.001 51.998 151.643 51.998 135.168C51.998 118.691 38.1196 105.335 20.9985 105.335C3.87924 105.335 -10.001 118.691 -10.001 135.168Z" fill="#AD84FF"></path>
                                                <path d="M28.749 64.3117C28.749 78.7296 40.8927 90.4163 55.8745 90.4163C70.8563 90.4163 83 78.7296 83 64.3117C83 49.8954 70.8563 38.207 55.8745 38.207C40.8927 38.207 28.749 49.8954 28.749 64.3117Z" fill="#AD84FF"></path>
                                                <path d="M82.9996 120.249C82.9996 144.964 103.819 165 129.501 165C155.181 165 176 144.964 176 120.249C176 95.5342 155.181 75.5 129.501 75.5C103.819 75.5 82.9996 95.5342 82.9996 120.249Z" fill="#AD84FF"></path>
                                                <path d="M98.4976 23.2928C98.4976 43.8887 115.848 60.5856 137.249 60.5856C158.65 60.5856 176 43.8887 176 23.2928C176 2.69692 158.65 -14 137.249 -14C115.848 -14 98.4976 2.69692 98.4976 23.2928Z" fill="#AD84FF"></path>
                                                <path d="M-10.0011 8.37466C-10.0011 20.7322 0.409554 30.7493 13.2503 30.7493C26.0911 30.7493 36.5 20.7322 36.5 8.37466C36.5 -3.98287 26.0911 -14 13.2503 -14C0.409554 -14 -10.0011 -3.98287 -10.0011 8.37466Z" fill="#AD84FF"></path>
                                                <path d="M-2.24881 82.9565C-2.24881 87.0757 1.22081 90.4147 5.50108 90.4147C9.78135 90.4147 13.251 87.0757 13.251 82.9565C13.251 78.839 9.78135 75.5 5.50108 75.5C1.22081 75.5 -2.24881 78.839 -2.24881 82.9565Z" fill="#AD84FF"></path>
                                                <path d="M55.8744 12.1044C55.8744 18.2841 61.0788 23.2926 67.5001 23.2926C73.9196 23.2926 79.124 18.2841 79.124 12.1044C79.124 5.92653 73.9196 0.917969 67.5001 0.917969C61.0788 0.917969 55.8744 5.92653 55.8744 12.1044Z" fill="#AD84FF"></path>
                                            </g>
                                        </svg>
                                    </span>
                                </div>
                                <input type='hidden' id='descuentos' value='0'>
                                <div class="font-weight-boldest font-size-h5">TOTAL</div>
                                <div class="text-right d-flex flex-column">

                                    <span class="font-weight-boldest font-size-h3 line-height-sm" id='total'><?php echo $moneda.number_format(00,2,'.',',');?></span>
                                    <input type="hidden" name="ttl" id='ttl'>

                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
</div>


<script src="<?php echo base_url(); ?>public/assets/js/impresora.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/print-js/1.6.0/print.js" integrity="sha512-/fgTphwXa3lqAhN+I8gG8AvuaTErm1YxpUjbdCvwfTMyv8UZnFyId7ft5736xQ6CyQN4Nzr21lBuWWA9RTCXCw==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script type="text/javascript">
var moneda = '<?php echo $moneda; ?>';
var regimen = <?php echo $regimen; ?>;
var user_type = '<?php echo $user_type;?>';
var rol = '<?php echo $rol;?>';
var addProduct = false;

$(document).ready(function() {
    $(window).keydown(function(event){
        if(event.keyCode == 13) {
            event.preventDefault();
            return false;
        }
    });
    $('.efectivo').hide();
    $('.tarjeta').hide();
    $('.trans').hide();
    $('.cheque').hide();
    $('#ms_error').hide();
    $('.add').hide();
    $('#thPrecioUni').hide();
    $('#codigoAuth').hide();
    <?php if($pro != ''):?>
    search();
    addOption('<?php echo $pro;?>');
    <?php endif;?>

});

$(document).ready(function() {
    $(window).keydown(function(event){
        if(event.keyCode == 13) {
            event.preventDefault();
            return false;
        }
    });
});

nw_credito = false;

function toggleDiasCreditoVenta() {
    if (nw_credito || $('#credito_venta').is(':checked')) {
        $('#wrap_dias_credito_venta').show(300);
        $('#dias_credito_venta').attr('required', true);
    } else {
        $('#wrap_dias_credito_venta').hide(300);
        $('#dias_credito_venta').removeAttr('required').val('');
    }
}

function new_credito() {
    if (!nw_credito) {
        $('#pago').removeAttr('required');
        $('#metodo').removeAttr('required');
        $('.factura').attr('hidden', true);
        nw_credito = true;
        $('#resumen').hide(500);

    } else {
        if (user_type == '1' || rol == '4') {
            $('#metodo').attr('required', true);
            $('#resumen').show(500);
            $('#pago').attr('required', true);
        }
        nw_credito = false;
        $('.factura').removeAttr('hidden');
    }
    toggleDiasCreditoVenta();
    verificarCodigo();
}

var vAdd = true;

function addInfo() {
    if (vAdd == true) {
        $('.add').show(500);
        vAdd = false;
    } else {
        $('.add').hide(500);
        vAdd = true;
    }

}



function getNit() {
    var str = $('#nit').val();
    var nit = str.replace(/-/g, "");
    var leng_nit = nit.length;
    if (leng_nit >= 7) {
        $.ajax({
            type: "POST",
            url: '<?php echo base_url();?>admin/getNit/',
            data: {
                nit: nit,
            },
            beforeSend: function() {
                $('#spinnerName').addClass('spinner');
            },
            success: function(response) {
                $('#phone').val('');
                $('#email_new_client').val('');
                $('#address').val('');

                $('#prueba').attr('value', '2');
                jQuery('#my').removeAttr('checked');
                jQuery('#mn').attr('checked', 'checked');
                client_type(2);
                $('#msClient').html('');


                var data = JSON.parse(response);
                if (data == 'NIT no encontrado') {
                    $('#nombre_cliente').val('NIT no encontrado');
                    $('#spinnerName').removeClass('spinner');
                    $('#prueba').attr('value', '2');
                } else {

                    if (data.length == 2) {
                        var data1 = data['1'].replace(',', ' ');
                        var data0 = data['0'].replace(',', ' ');
                        $('#nombre_cliente').val(data1 + ' , ' + data0);
                    } else {

                        $('#nombre_cliente').val(data['0']);
                    }

                    $('#spinnerName').removeClass('spinner');
                    $('#prueba').attr('value', '2');
                    jQuery('input[name=new_client]').val(1);
                    jQuery('#my').removeAttr('checked');
                    jQuery('#mn').attr('checked', 'checked');
                    client_type(2);

                }


            },
            error: function(e) {
                console.log("ERROR : ", e);
            }
        });
    } else {
        console.log('datos no encontrados');
        $('#spinnerNit').removeClass('spinner');
        $('#nombre_cliente').val('Consumidor Final');
        $('#address').val('ciudad');
        $('#errorNit').html('');
        jQuery('#mn').attr('checked', 'checked');
        jQuery('#my').removeAttr('checked');
        $('#prueba').attr('value', '2');
        client_type(2);
        $('#msClient').html('');
    }

}

function metodo_pago(value) {
    $('.efectivo').hide();
    $('.tarjeta').hide();
    $('.trans').hide();
    $('.cheque').hide();
    let ttl = $('#ttl').val();

    if (value == 'Efectivo') {
        $('.efectivo').show(500);
        $('#pago').attr('required', true);
        $('#pago').val(ttl);
    } else {
        $('.efectivo').hide(500);
        $('#pago').removeAttr('required');
    }

    if (value == 'Tarjeta') {
        $('.tarjeta').show(500);
        $('#voucher').attr('required', true);
        $('#pago').val(ttl);
    } else {
        $('.tarjeta').hide(500);
        $('#voucher').removeAttr('required');
    }

    if (value == 'Transferencia') {
        $('.trans').show(500);
        $('#trans').attr('required', true);
        $('#pago').val(ttl);
    } else {
        $('.trans').hide(500);
        $('#trans').removeAttr('required');
    }

    if (value == 'Cheque') {
        $('.cheque').show(500);
        $('#cheque').attr('required', true);
        $('#pago').val(ttl);
    } else {
        $('.cheque').hide(500);
        $('#cheque').removeAttr('required');
    }
}

function cambio() {
    let pago = $('#pago').val();
    let cancelar = $('#ttl').val();
    let total = pago - cancelar;
    if (pago > 0) {
        $('#changee').val(total.toFixed(2));
        $('#change').html(moneda + total.toFixed(2));
    } else {
        $('#changee').val('0');
        $('#change').html(moneda + '0.0');
    }
    if (total < 0) {
        $('#changee').val('0');
        $('#change').html(moneda + '0.0');

    }
}

function clients(value) {
    var str = value;
    var nit = str.replace(/-/g, "");
    if (nit.length >= 1) {
        $.ajax({
            type: "POST",
            url: '<?php echo base_url();?>admin/search/clients',
            data: {
                nit: nit,
            },
            beforeSend: function() {
                $('#spinnerNit').addClass('spinner');
            },
            success: function(response) {
                if (response == '0') {
                    getNit();
                } else {
                    var data = JSON.parse(response);
                    $('#nombre_cliente').val(data[0].name + ' , ' + data[0].last_name);
                    $('#phone').val(data[0].phone);
                    $('#email_new_client').val(data[0].email);
                    $('#address').val(data[0].address);
                    $('#client_id').val(data[0].client_id);

                    jQuery('input[name=new_client]').val(0);
                    if (data[0].type == 1) {
                        $('#prueba').attr('value', '1');
                        jQuery('#mn').removeAttr('checked');
                        jQuery('#farma').removeAttr('checked');
                        jQuery('#ferretero').removeAttr('checked');
                        jQuery('#my').attr('checked', 'checked');
                        client_type(1);
                        $('#msClient').html(
                            '<label class="text-info" > <b> Cliente mayorista </b> </label>');
                    }
                    else if(data[0].type == 3) {
                        $('#prueba').attr('value', '3');
                        jQuery('#mn').removeAttr('checked');
                        jQuery('#my').removeAttr('checked');
                        jQuery('#ferretero').removeAttr('checked');
                        jQuery('#farma').attr('checked', 'checked');
                        client_type(3);
                        $('#msClient').html(
                            '<label class="text-info" > <b> Cliente socio </b> </label>');
                    }
                    else if(data[0].type == 4) {
                        $('#prueba').attr('value', '4');
                        jQuery('#mn').removeAttr('checked');
                        jQuery('#my').removeAttr('checked');
                        jQuery('#farma').removeAttr('checked');
                        jQuery('#ferretero').attr('checked', 'checked');
                        client_type(4);
                        $('#msClient').html(
                            '<label class="text-info" > <b> Cliente ferretero </b> </label>');
                    }else {
                        $('#prueba').attr('value', '2');
                        jQuery('#mn').attr('checked', 'checked');
                        jQuery('#my').removeAttr('checked');
                        jQuery('#farma').removeAttr('checked');
                        jQuery('#ferretero').removeAttr('checked');
                        client_type(2);
                        $('#msClient').html('');
                    }

                }
                $('#errorNit').html('');
                $('#spinnerNit').removeClass('spinner');
            },
            error: function(e) {
                $('#spinnerNit').removeClass('spinner');
                $('#nombre_cliente').val('Consumidor Final');
                $('#address').val('ciudad');
                $('#errorNit').html('');
                jQuery('#mn').attr('checked', 'checked');
                jQuery('#my').removeAttr('checked');
                client_type(2);
                $('#msClient').html('');
                console.log("ERROR : ", e);
            }
        });

    } else if (nit == 'c/f' || nit == 'cf' || nit == 'C/F' || nit == 'CF') {
        $('#spinnerNit').removeClass('spinner');
        $('#nombre_cliente').val('Consumidor Final');
        $('#address').val('ciudad');
        $('#errorNit').html('');
        $('#mn').attr('checked', 'checked');
        $('#my').removeAttr('checked');
        client_type(2);
        $('#msClient').html('');


    } else {
        $('#spinnerNit').removeClass('spinner');
        $('#nombre_cliente').val('');
        $('#errorNit').html('<small class="text-danger" >Ingrese un NIT Válido </small>');
        $('#mn').attr('checked', 'checked');
        $('#my').removeAttr('checked');
        client_type(2);
        $('#msClient').html('');

    }
}


function search() {

    var name = $('#name_pr').val();
    var client_type = 2;
    if (typeof mayorista !== 'undefined' && mayorista) client_type = 1;
    else if (typeof cl_farma !== 'undefined' && cl_farma) client_type = 3;
    else if (typeof cl_ferretero !== 'undefined' && cl_ferretero) client_type = 4;
    else if ($('#prueba').length && $('#prueba').val()) client_type = parseInt($('#prueba').val(), 10) || 2;

    $.ajax({
        type: "POST",
        url: '<?php echo base_url();?>admin/search/productSale',
        data: {
            name: name,
            client_type: client_type,
        },
        beforeSend: function() {
            $('#spinnerPr').addClass('spinner');
        },
        success: function(response) {
            $('#spinnerPr').removeClass('spinner');
            var data = JSON.parse(response);
            $('#resultado').html(data.table);
            if (data.scan > 0) {
                $('#click').trigger("click");
            }
            $('#name_pr').val('');
            $('#name_pr').focus();
        },

        error: function(e) {
            console.log("ERROR : ", e);
        }
    });

}
var mayorista = false;
var cl_farma = false;
var cl_ferretero = false;

function client_type(value) {
    if (value == 2) {
        mayorista = false;
        cl_farma  = false;
        cl_ferretero = false;
        $('.client-my').css('display', 'none');
        $('.client-farma').css('display', 'none');
        $('.client-ferretero').css('display', 'none');
        $('.client-mn').css('display', 'block');
        $('.discount').prop("readonly", false);
        // sum();
    } else if(value == 3) {
        mayorista = false;
        cl_farma = true;
        cl_ferretero = false;
        $('.client-farma').css('display', 'block');
        $('.client-ferretero').css('display', 'none');
        $('.client-my').css('display', 'none');
        $('.client-mn').css('display', 'none');
        $('.discount').prop("readonly", true);
        $('.discount').val(0);
        // sum();
    } else if(value == 4) {
        mayorista = false;
        cl_farma = false;
        cl_ferretero = true;
        $('.client-ferretero').css('display', 'block');
        $('.client-farma').css('display', 'none');
        $('.client-my').css('display', 'none');
        $('.client-mn').css('display', 'none');
        $('.discount').prop("readonly", true);
        $('.discount').val(0);
    } else if(value == 1) {
        mayorista = true;
        cl_farma = false;
        cl_ferretero = false;
        $('.client-my').css('display', 'block');
        $('.client-farma').css('display', 'none');
        $('.client-ferretero').css('display', 'none');
        $('.client-mn').css('display', 'none');
        $('.discount').prop("readonly", true);
        $('.discount').val(0);
        // sum();
    }
    // console.log("Products", $("input[name='product[]']").length);
    $("input[name='product[]']").each(function() {
        var prod_id = $(this).val();
        // console.log("Product ID: ", prod_id);
        sum(prod_id, prod_id)
    });
}

function removeOption(i) {
    $('#producto-' + i).remove();
    $('#mensaje-' + i).remove();
    sum()
    if ($('.total').length == 0)
        $('#list_products').hide(500);
}

function addOption($product_id) {

    var productoss = $('#productoss-' + $product_id).val();

    if (productoss == $product_id) {
        var aumentar = parseFloat($('.aumentar-' + $product_id).val());
        if (aumentar < $('#max_vendidos-' + $product_id).val()) {
            $('.aumentar-' + $product_id).val(aumentar + 1);
            $('.aumentar-' + $product_id).focus();
            sum($product_id,$product_id);
        }
       // $('#resultado').html('');

    } else {
        $('#list_products').show(500);
        if (!addProduct) {
            addProduct = true;
            var id = Math.floor(Math.random() * 300) + 10;
            $.ajax({
                type: "POST",
                url: '<?php echo base_url();?>admin/get_productos/' + $product_id + '/' + id,
                success: function(response) {
                    addProduct = false;
                    $('#products').append(response);
                    $('#mensaje-' + $product_id).hide();
                    sum($product_id,$product_id);
                    clients($('#nit').val());
                },
                beforeSend: function(){
                addProduct = true;
                //    $('#resultado').html('');
                },
                error: function(e) {
                    addProduct = false;
                    console.log("ERROR : ", e);
                }
            });
        } else {
            console.log("Espera a que se agregue el producto");
        }
    }

}

function searchEmail() {
    var email = $('#email_new_client').val();
    var ID = '0';
    $.ajax({
        type: "POST",
        url: '<?php echo base_url();?>admin/search/search_email/client',
        data: {
            email: email,
            ID: ID,
        },
        success: function(response) {

            if (response == 1) {
                $('#msg_new_client').html(" ");
            } else if (response == 0) {
                $('#msg_new_client').html("");
            } else if (response == 2) {
                $('#msg_new_client').html(" ");
            }
        },
        error: function(e) {
            console.log("ERROR : ", e);
        }
    });
}

function submitform(value) {
    var fPago = $('#metodo').val();
    var elementos = document.getElementsByClassName("product_name").length;
    if (!validateSaleBeforeSubmit()) {
        return false;
    }
    if (nw_credito && !$('#dias_credito_venta').val()) {
        alert('Selecciona el plazo de crédito (1-30, 31-60, 61-90 o más de 91 días).');
        $('#dias_credito_venta').focus();
        return false;
    }
    $("#sale_form").attr("action", "<?php echo base_url().'admin/ventas/create/'.$code;?>");
    if (nw_credito && elementos > 0) {
        $('.nueva_venta').attr('disabled', true);
        print_recibo_voucher();
    } else if ((fPago != '' && (user_type == '1' || rol == '4') && elementos > 0) || (fPago == '' && user_type != '1' && rol == '8' && elementos > 0) || (fPago == '' && user_type != '1' && rol == '10' && elementos > 0)) {
        $('.nueva_venta').attr('disabled', true);
        print_recibo_voucher();
    } else {
        $('#ms_error').show(500);
    }
}

function buildSaleFormData() {
        var formData = $("#sale_form").serialize();
        // crédito/plazo viven en el sidebar: forzar en el POST
        if (nw_credito || $('#credito_venta').is(':checked')) {
            var dias = $('#dias_credito_venta').val() || '';
            formData += '&credito=1&dias_credito=' + encodeURIComponent(dias);
        }
        return formData;
    }

function print_recibo() {
        
        $.ajax({
            type: "POST",
            url: '<?php echo base_url().'admin/ventas/create/'.$code;?>',
            data: buildSaleFormData(),
            beforeSend: function() {
                
            },
            success: function(response) {
                if(response == 1){
                    window.open("<?php echo base_url();?>admin/reciboDirecto/<?php echo $code;?>");
                    window.location.href = '<?php echo base_url();?>admin/ventas/';
                }
                if(response == 2){
                    window.open("<?php echo base_url();?>admin/reciboDirecto/<?php echo $code;?>");
                    window.location.href = '<?php echo base_url();?>admin/creditos/';
                }
            },
            error: function(e) {
                //alert(e);
            }
        });
    }
    
    function print_recibo_voucher() {
        
        $.ajax({
            type: "POST",
            url: '<?php echo base_url().'admin/ventas/create/'.$code;?>',
            data: buildSaleFormData(),
            beforeSend: function() {
                
            },
            success: function(response) {
                if(response == 0 || response === '0'){
                    $('.nueva_venta').removeAttr('disabled');
                    alert('No se puede vender: hay productos con precio en 0 o menor al costo.');
                    return;
                }
                if(response == 1){
                    window.open("<?php echo base_url();?>admin/export_pdf/voucher_sale/<?php echo $code;?>");
                    window.location.href = '<?php echo base_url();?>admin/ventas/';
                }
                if(response == 2){
                    window.open("<?php echo base_url();?>admin/reciboDirecto/<?php echo $code;?>");
                    window.location.href = '<?php echo base_url();?>admin/creditos/';
                }
            },
            error: function(e) {
                $('.nueva_venta').removeAttr('disabled');
            }
        });
    }


function saveform(value) {
    var fPago = $('#metodo').val();
    var elementos = document.getElementsByClassName("product_name").length;
    if (!validateSaleBeforeSubmit()) {
        return false;
    }
    if (nw_credito && !$('#dias_credito_venta').val()) {
        alert('Selecciona el plazo de crédito (1-30, 31-60, 61-90 o más de 91 días).');
        $('#dias_credito_venta').focus();
        return false;
    }
    $("#sale_form").attr("action", "<?php echo base_url().'admin/ventas/create/'.$code;?>");
    if (nw_credito && elementos > 0) {
        $('.nueva_venta').attr('disabled', true);
        guardar_recibo();
    } else if ((fPago != '' && (user_type == '1' || rol == '4') && elementos > 0) || (fPago == '' && user_type != '1' && rol == '8' && elementos > 0) || (fPago == '' && user_type != '1' && rol == '10' && elementos > 0)) {
        $('.nueva_venta').attr('disabled', true);
        guardar_recibo();
    } else {
        $('#ms_error').show(500);
    }
}

function guardar_recibo() {
        
        $.ajax({
            type: "POST",
            url: '<?php echo base_url().'admin/ventas/apply/'.$code;?>',
            data: buildSaleFormData(),
            beforeSend: function() {
                
            },
            success: function(response) {
                window.location.href = '<?php echo base_url();?>admin/ventas/';
            },
            error: function(e) {
                //alert(e);
            }
        });
    }




function getCodigo(code) {
    var leng_code = code.length;
    var valor = 'descuentos';
    if (leng_code > 0) {
        $.ajax({
            type: "POST",
            url: '<?php echo base_url();?>admin/checkCodigos/',
            data: {
                code: code,
                valor: valor,
            },
            beforeSend: function() {
                $('#spinnerCode').addClass('spinner');
            },
            success: function(response) {
                if (response == 1) {
                    $('#spinnerCode').removeClass('spinner');
                    $('#mensajeError').html('<small class="text-success" >Código aceptado</small>');
                    if (valor == 'descuentos') {
                        $('.nueva_venta').removeAttr('hidden');
                        $('#descuentos').val('1');
                    }
                } else {
                    $('#spinnerCode').removeClass('spinner');
                    $('#mensajeError').html('<small class="text-danger" >Código incorrecto</small>');
                    if (valor == 'descuentos') {
                        $('.nueva_venta').attr('hidden', true);
                        $('#descuentos').val('0');
                    }
                }

            },
            error: function(e) {
                console.log("ERROR : ", e);
            }
        });
    } else {
        $('.nueva_venta').attr('hidden', true);
        $('#mensajeError').html('<small class="text-info" >Ingrese un código </small>');
    }
}

function verificarCodigo () {
    var descuentos = $('#descuentos').val();
    var sumaDescuento = 0;
    $('.discount').each(function() 
    {
        sumaDescuento += parseFloat($(this).val());
    });

    if (sumaDescuento > 0 && descuentos == 0) {
        $('#codigoAuth').show(500);
        $('.nueva_venta').attr('hidden', true);
    } else {
        if (sumaDescuento == 0) {
            $('#codigoAuth').hide(500);
        }
        $('.nueva_venta').removeAttr('hidden');
    }
}

function getActiveUnitPrice(i) {
    if (typeof mayorista !== 'undefined' && mayorista) return parseFloat($('#price_my-' + i).val()) || 0;
    if (typeof cl_farma !== 'undefined' && cl_farma) return parseFloat($('#price_farma-' + i).val()) || 0;
    if (typeof cl_ferretero !== 'undefined' && cl_ferretero) return parseFloat($('#price_ferretero-' + i).val()) || 0;
    return parseFloat($('#price-' + i).val()) || 0;
}

function updateLineMessages(i) {
    var parts = [];
    var $row = $('#producto-' + i);
    if ($row.attr('data-stock-ok') === '0') {
        parts.push('Error: Cantidad no disponible en stock');
    }
    if ($row.attr('data-price-ok') === '0') {
        parts.push($row.attr('data-price-msg') || 'Error: precio inválido');
    }
    if (parts.length) {
        $('#mensaje-' + i).show(500).html('<td colspan="12"><small class="text-danger">' + parts.join('<br>') + '</small></td>');
    } else {
        $('#mensaje-' + i).hide(200).html('');
    }
}

function refreshSaleButtons() {
    var blocked = false;
    $('#products tr[id^="producto-"]').each(function () {
        if ($(this).attr('data-stock-ok') === '0' || $(this).attr('data-price-ok') === '0') {
            blocked = true;
            return false;
        }
    });
    if (blocked) {
        $('#submit2').attr('disabled', true);
        $('.nueva_venta').attr('disabled', true);
    } else {
        $('#submit2').removeAttr('disabled');
        $('.nueva_venta').removeAttr('disabled');
    }
}

function validateLinePrice(i) {
    var costo = parseFloat($('#precioProducto-' + i).val());
    if (isNaN(costo)) costo = parseFloat($('#cost-' + i).val()) || 0;
    var precio = getActiveUnitPrice(i);
    var $row = $('#producto-' + i);
    if (precio <= 0) {
        $row.attr('data-price-ok', '0');
        $row.attr('data-price-msg', 'Error: el precio de venta debe ser mayor a 0');
        updateLineMessages(i);
        refreshSaleButtons();
        return false;
    }
    if (precio < costo) {
        $row.attr('data-price-ok', '0');
        $row.attr('data-price-msg', 'Error: el precio (' + moneda + precio.toFixed(2) + ') es menor al costo (' + moneda + costo.toFixed(2) + ')');
        updateLineMessages(i);
        refreshSaleButtons();
        return false;
    }
    $row.attr('data-price-ok', '1');
    $row.removeAttr('data-price-msg');
    updateLineMessages(i);
    refreshSaleButtons();
    return true;
}

function validateSaleBeforeSubmit() {
    var ok = true;
    var firstBad = null;
    $('#products tr[id^="producto-"]').each(function () {
        var idAttr = $(this).attr('id') || '';
        var i = idAttr.replace('producto-', '');
        if (!validateLinePrice(i) || $(this).attr('data-stock-ok') === '0') {
            ok = false;
            if (!firstBad) firstBad = $('#mensaje-' + i);
        }
    });
    if (!ok) {
        alert('No se puede vender: hay productos sin precio válido, con precio menor al costo o sin stock suficiente.');
        if (firstBad && firstBad.length) {
            $('html, body').animate({ scrollTop: firstBad.offset().top - 120 }, 300);
        }
        refreshSaleButtons();
        return false;
    }
    return true;
}

function sum(id, i, v) {
    $('#metodo').val('');

    var cantidad = parseFloat($('#amount-' + i).val()) || 0;
    if (cantidad <= 0) cantidad = 1;

    var descuento = parseFloat($('#discount-' + i).val()) || 0;
    var prPrice = parseFloat($('#prPrice-' + i).val()) || 0;
    var prPrice_farma = parseFloat($('#prPrice_farma-' + i).val()) || 0;
    var prPrice_ferretero = parseFloat($('#prPrice_ferretero-' + i).val()) || 0;
    var prPrice_my = parseFloat($('#prPrice_my-' + i).val()) || 0;
    var flete = parseFloat($('#flete-' + i).val()) || 0;
    if (flete < 0) flete = 0;
    var fleteUnit = flete / cantidad;

    var precio_base = parseFloat($('#price_base-' + i).val());
    var precio_base_farma = parseFloat($('#price_base_farma-' + i).val());
    var precio_base_ferretero = parseFloat($('#price_base_ferretero-' + i).val());
    var precio_base_my = parseFloat($('#price_base_my-' + i).val());
    if (isNaN(precio_base)) precio_base = prPrice;
    if (isNaN(precio_base_farma)) precio_base_farma = prPrice_farma;
    if (isNaN(precio_base_ferretero)) precio_base_ferretero = prPrice_ferretero;
    if (isNaN(precio_base_my)) precio_base_my = prPrice_my;

    $('#mensaje-' + i).queue(function(n)
    {
        $.ajax({
              type: "POST",
              url: '<?php echo base_url();?>admin/compare_stock',
              data: "c="+cantidad+'|'+id,
              dataType: "html",
              error: function(){
              },
              success: function(data)
              {
                if (data == "success")
                {
                    $('#producto-' + i).attr('data-stock-ok', '1');
                }
                else {
                    $('#producto-' + i).attr('data-stock-ok', '0');
                }
                updateLineMessages(i);
                refreshSaleButtons();
                n();
              }
          });
     });

    // v=2: usuario editó precio público (precio final visible)
    if(v == 2)
    {
        var precio_final_edit = parseFloat($('#price-' + i).val()) || 0;
        precio_base = precio_final_edit - fleteUnit;
        if (precio_base < 0) precio_base = 0;
        $('#price_base-' + i).val(precio_base.toFixed(2));

        if (precio_base <= prPrice && !mayorista)
        {
            var diferencia      = prPrice - precio_base;
            var newPorcentaje   = (prPrice > 0) ? (diferencia / prPrice) * 100 : 0;
            $('#discount-' + i).val(newPorcentaje.toFixed(2));
            descuento = newPorcentaje;
        } else {
            $("#discount-"+i).val(0);
            descuento = 0;
        }
    }

    // v=3: usuario editó descuento -> recalcular base desde catálogo
    if(v == 3)
    {
        if (descuento >= 0 && !mayorista)
        {
            precio_base = prPrice - (descuento * prPrice) / 100;
            if (precio_base < 0) precio_base = 0;
            $('#price_base-' + i).val(precio_base.toFixed(2));
        }
    }

    // v=4: precio farmacia editado
    if(v == 4)
    {
        var precio_final_farma_edit = parseFloat($('#price_farma-' + i).val()) || 0;
        precio_base_farma = precio_final_farma_edit - fleteUnit;
        if (precio_base_farma < 0) precio_base_farma = 0;
        $('#price_base_farma-' + i).val(precio_base_farma.toFixed(2));
    }

    // v=5: precio ferretero editado
    if(v == 5)
    {
        var precio_final_ferretero_edit = parseFloat($('#price_ferretero-' + i).val()) || 0;
        precio_base_ferretero = precio_final_ferretero_edit - fleteUnit;
        if (precio_base_ferretero < 0) precio_base_ferretero = 0;
        $('#price_base_ferretero-' + i).val(precio_base_ferretero.toFixed(2));
    }

    // v=6: precio mayorista editado
    if(v == 6)
    {
        var precio_final_my_edit = parseFloat($('#price_my-' + i).val()) || 0;
        precio_base_my = precio_final_my_edit - fleteUnit;
        if (precio_base_my < 0) precio_base_my = 0;
        $('#price_base_my-' + i).val(precio_base_my.toFixed(2));
    }

    // Precio unitario final = base + (flete / cantidad)
    var precio = precio_base + fleteUnit;
    var precio_farma = precio_base_farma + fleteUnit;
    var precio_ferretero = precio_base_ferretero + fleteUnit;
    var precio_my = precio_base_my + fleteUnit;

    $('#price-' + i).val(precio.toFixed(2));
    $('#price_farma-' + i).val(precio_farma.toFixed(2));
    $('#price_ferretero-' + i).val(precio_ferretero.toFixed(2));
    $('#price_my-' + i).val(precio_my.toFixed(2));

    var delivery = 0;
    if ($("#delivery_cost").val() != "")
        delivery = parseFloat($("#delivery_cost").val());

    var total = cantidad * precio;

    verificarCodigo();
    validateLinePrice(i);

    $('#sub-' + i).html(moneda + total.toFixed(2));
    $('#subt-' + i).val(total.toFixed(2));

    var total_my = cantidad * precio_my;
    var total_farma = cantidad * precio_farma;
    var total_ferretero = cantidad * precio_ferretero;

    $('#sub_my-' + i).html(moneda + ' ' + total_my.toFixed(2));
    $('#subt_my-' + i).val(total_my.toFixed(2));

    $('#sub_farma-' + i).html(moneda + ' ' + total_farma.toFixed(2));
    $('#subt_farma-' + i).val(total_farma.toFixed(2));

    $('#sub_ferretero-' + i).html(moneda + ' ' + total_ferretero.toFixed(2));
    $('#subt_ferretero-' + i).val(total_ferretero.toFixed(2));

    if (!mayorista && cl_farma==false && cl_ferretero==false)
    {
        var suma = 0;
        $('.total').each(function() {
            suma += parseFloat($(this).val());
        });

        total = suma + delivery;
        $('#total').html(moneda + total.toFixed(2));
        $('#total_a').html(moneda + total.toFixed(2));
        $('#ttl').val(total.toFixed(2));
        $('#pago').val(total.toFixed(2));
    }
    else if(cl_farma)
    {
        var suma = 0;
        $('.total_farma').each(function() {
            suma += parseFloat($(this).val());
        });

        total = suma + delivery;
        $('#total').html(moneda + total.toFixed(2));
        $('#total_a').html(moneda + total.toFixed(2));
        $('#ttl').val(total.toFixed(2));
        $('#pago').val(total.toFixed(2));
    }
    else if(cl_ferretero)
    {
        var suma = 0;
        $('.total_ferretero').each(function() {
            suma += parseFloat($(this).val() || 0);
        });

        total = suma + delivery;
        $('#total').html(moneda + total.toFixed(2));
        $('#total_a').html(moneda + total.toFixed(2));
        $('#ttl').val(total.toFixed(2));
        $('#pago').val(total.toFixed(2));
    }
    else
    {
        var suma = 0;
        $('.total_my').each(function() {
            suma += parseFloat($(this).val());
        });

        total = suma + parseFloat(delivery);
        $('#total').html(moneda + total.toFixed(2));
        $('#total_a').html(moneda + total.toFixed(2));
        $('#ttl').val(total.toFixed(2));
        $('#pago').val(total.toFixed(2));
    }
    cambio();


    if (total == 0)
    {
        $(".nueva_venta").hide(500);
    }
    else
    {
        $(".nueva_venta").show(500);
        $('#list_products').show(500);

    }

}

</script>

<script>
$(".form").bind("button", function() {
    $(this).find(':a[class=button]').prop('disabled', true);
});
</script>
