<?php $esc = function($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }; ?>
<?php echo $header; ?><?php echo $column_left; ?>
<div id="content">
  <div class="page-header">
    <div class="container-fluid">
      <div class="pull-right">
        <button type="submit" form="form-colibrix-gateway" data-toggle="tooltip" title="<?php echo $button_save; ?>" class="btn btn-primary"><i class="fa fa-save"></i></button>
        <a href="<?php echo $cancel; ?>" data-toggle="tooltip" title="<?php echo $button_cancel; ?>" class="btn btn-default"><i class="fa fa-reply"></i></a>
      </div>
      <h1><?php echo $heading_title; ?></h1>
      <ul class="breadcrumb">
        <?php foreach ($breadcrumbs as $breadcrumb) { ?>
        <li><a href="<?php echo $breadcrumb['href']; ?>"><?php echo $esc($breadcrumb['text']); ?></a></li>
        <?php } ?>
      </ul>
    </div>
  </div>
  <div class="container-fluid">
    <?php if ($error_warning) { ?>
    <div class="alert alert-danger"><i class="fa fa-exclamation-circle"></i> <?php echo $error_warning; ?>
      <button type="button" class="close" data-dismiss="alert">&times;</button>
    </div>
    <?php } ?>
    <div class="panel panel-default">
      <div class="panel-heading">
        <h3 class="panel-title"><i class="fa fa-pencil"></i> <?php echo $text_edit; ?></h3>
      </div>
      <div class="panel-body">
        <form action="<?php echo $action; ?>" method="post" enctype="multipart/form-data" id="form-colibrix-gateway" class="form-horizontal">
          <ul class="nav nav-tabs">
            <li class="active"><a href="#tab-general" data-toggle="tab"><?php echo $tab_general; ?></a></li>
            <li><a href="#tab-card" data-toggle="tab"><?php echo $tab_card; ?></a></li>
            <li><a href="#tab-apm" data-toggle="tab"><?php echo $tab_apm; ?></a></li>
            <li><a href="#tab-gateway" data-toggle="tab"><?php echo $tab_gateway; ?></a></li>
            <li><a href="#tab-statuses" data-toggle="tab"><?php echo $tab_statuses; ?></a></li>
          </ul>
          <div class="tab-content">
            <div class="tab-pane active" id="tab-general">
              <div class="form-group">
                <label class="col-sm-2 control-label" for="input-status"><?php echo $entry_status; ?></label>
                <div class="col-sm-10">
                  <select name="colibrix_gateway_status" id="input-status" class="form-control">
                    <option value="1" <?php echo $colibrix_gateway_status ? 'selected="selected"' : ''; ?>><?php echo $text_enabled; ?></option>
                    <option value="0" <?php echo !$colibrix_gateway_status ? 'selected="selected"' : ''; ?>><?php echo $text_disabled; ?></option>
                  </select>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-2 control-label" for="input-geo-zone"><?php echo $entry_geo_zone; ?></label>
                <div class="col-sm-10">
                  <select name="colibrix_gateway_geo_zone_id" id="input-geo-zone" class="form-control">
                    <option value="0"><?php echo $text_all_zones; ?></option>
                    <?php foreach ($geo_zones as $geo_zone) { ?>
                    <option value="<?php echo (int)$geo_zone['geo_zone_id']; ?>" <?php echo ((int)$geo_zone['geo_zone_id'] === (int)$colibrix_gateway_geo_zone_id) ? 'selected="selected"' : ''; ?>><?php echo $esc($geo_zone['name']); ?></option>
                    <?php } ?>
                  </select>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-2 control-label" for="input-sort-order"><?php echo $entry_sort_order; ?></label>
                <div class="col-sm-10">
                  <input type="text" name="colibrix_gateway_sort_order" value="<?php echo $esc($colibrix_gateway_sort_order); ?>" id="input-sort-order" class="form-control" />
                </div>
              </div>
            </div>
            <div class="tab-pane" id="tab-card">
              <div class="form-group">
                <label class="col-sm-2 control-label" for="input-card-enabled"><?php echo $entry_card_enabled; ?></label>
                <div class="col-sm-10">
                  <select name="colibrix_gateway_card_enabled" id="input-card-enabled" class="form-control">
                    <option value="1" <?php echo $colibrix_gateway_card_enabled ? 'selected="selected"' : ''; ?>><?php echo $text_enabled; ?></option>
                    <option value="0" <?php echo !$colibrix_gateway_card_enabled ? 'selected="selected"' : ''; ?>><?php echo $text_disabled; ?></option>
                  </select>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-2 control-label" for="input-card-title"><?php echo $entry_card_title; ?></label>
                <div class="col-sm-10">
                  <input type="text" name="colibrix_gateway_card_title" value="<?php echo $esc($colibrix_gateway_card_title); ?>" id="input-card-title" class="form-control" />
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-2 control-label" for="input-card-description"><?php echo $entry_card_description; ?></label>
                <div class="col-sm-10">
                  <textarea name="colibrix_gateway_card_description" rows="3" id="input-card-description" class="form-control"><?php echo $esc($colibrix_gateway_card_description); ?></textarea>
                </div>
              </div>
              <div class="form-group <?php echo $error_project_id ? 'has-error' : ''; ?>">
                <label class="col-sm-2 control-label" for="input-project-id"><?php echo $entry_project_id; ?></label>
                <div class="col-sm-10">
                  <input type="text" name="colibrix_gateway_project_id" value="<?php echo $esc($colibrix_gateway_project_id); ?>" id="input-project-id" class="form-control" />
                  <?php if ($error_project_id) { ?><div class="text-danger"><?php echo $error_project_id; ?></div><?php } ?>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-2 control-label" for="input-api-key"><?php echo $entry_api_key; ?></label>
                <div class="col-sm-10">
                  <input type="password" name="colibrix_gateway_api_key" value="<?php echo $esc($colibrix_gateway_api_key); ?>" id="input-api-key" class="form-control" autocomplete="new-password" />
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-2 control-label" for="input-signature-key"><?php echo $entry_signature_key; ?></label>
                <div class="col-sm-10">
                  <input type="password" name="colibrix_gateway_signature_key" value="<?php echo $esc($colibrix_gateway_signature_key); ?>" id="input-signature-key" class="form-control" autocomplete="new-password" />
                </div>
              </div>
            </div>
            <div class="tab-pane" id="tab-apm">
              <div class="form-group">
                <label class="col-sm-2 control-label" for="input-apm-enabled"><?php echo $entry_apm_enabled; ?></label>
                <div class="col-sm-10">
                  <select name="colibrix_gateway_apm_enabled" id="input-apm-enabled" class="form-control">
                    <option value="1" <?php echo $colibrix_gateway_apm_enabled ? 'selected="selected"' : ''; ?>><?php echo $text_enabled; ?></option>
                    <option value="0" <?php echo !$colibrix_gateway_apm_enabled ? 'selected="selected"' : ''; ?>><?php echo $text_disabled; ?></option>
                  </select>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-2 control-label" for="input-apm-title"><?php echo $entry_apm_title; ?></label>
                <div class="col-sm-10">
                  <input type="text" name="colibrix_gateway_apm_title" value="<?php echo $esc($colibrix_gateway_apm_title); ?>" id="input-apm-title" class="form-control" />
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-2 control-label" for="input-apm-description"><?php echo $entry_apm_description; ?></label>
                <div class="col-sm-10">
                  <textarea name="colibrix_gateway_apm_description" rows="3" id="input-apm-description" class="form-control"><?php echo $esc($colibrix_gateway_apm_description); ?></textarea>
                </div>
              </div>
              <div class="form-group <?php echo $error_apm_project_id ? 'has-error' : ''; ?>">
                <label class="col-sm-2 control-label" for="input-apm-credential-project"><?php echo $entry_project_id; ?></label>
                <div class="col-sm-10">
                  <input type="text" name="colibrix_gateway_apm_project_id" value="<?php echo $esc($colibrix_gateway_apm_project_id); ?>" id="input-apm-credential-project" class="form-control" />
                  <?php if ($error_apm_project_id) { ?><div class="text-danger"><?php echo $error_apm_project_id; ?></div><?php } ?>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-2 control-label" for="input-apm-credential-api"><?php echo $entry_api_key; ?></label>
                <div class="col-sm-10">
                  <input type="password" name="colibrix_gateway_apm_api_key" value="<?php echo $esc($colibrix_gateway_apm_api_key); ?>" id="input-apm-credential-api" class="form-control" autocomplete="new-password" />
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-2 control-label" for="input-apm-credential-signature"><?php echo $entry_signature_key; ?></label>
                <div class="col-sm-10">
                  <input type="password" name="colibrix_gateway_apm_signature_key" value="<?php echo $esc($colibrix_gateway_apm_signature_key); ?>" id="input-apm-credential-signature" class="form-control" autocomplete="new-password" />
                </div>
              </div>
            </div>
            <div class="tab-pane" id="tab-gateway">
              <div class="form-group <?php echo $error_api_base_url ? 'has-error' : ''; ?>">
                <label class="col-sm-2 control-label" for="input-api-base-url"><span data-toggle="tooltip" title="<?php echo $help_api_base_url; ?>"><?php echo $entry_api_base_url; ?></span></label>
                <div class="col-sm-10">
                  <input type="text" name="colibrix_gateway_api_base_url" value="<?php echo $esc($colibrix_gateway_api_base_url); ?>" id="input-api-base-url" class="form-control" />
                  <?php if ($error_api_base_url) { ?><div class="text-danger"><?php echo $error_api_base_url; ?></div><?php } ?>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-2 control-label" for="input-test-mode"><?php echo $entry_test_mode; ?></label>
                <div class="col-sm-10">
                  <select name="colibrix_gateway_test_mode" id="input-test-mode" class="form-control">
                    <option value="1" <?php echo $colibrix_gateway_test_mode ? 'selected="selected"' : ''; ?>><?php echo $text_enabled; ?></option>
                    <option value="0" <?php echo !$colibrix_gateway_test_mode ? 'selected="selected"' : ''; ?>><?php echo $text_disabled; ?></option>
                  </select>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-2 control-label" for="input-debug-mode"><span data-toggle="tooltip" title="<?php echo $help_debug_mode; ?>"><?php echo $entry_debug_mode; ?></span></label>
                <div class="col-sm-10">
                  <select name="colibrix_gateway_debug_mode" id="input-debug-mode" class="form-control">
                    <option value="1" <?php echo $colibrix_gateway_debug_mode ? 'selected="selected"' : ''; ?>><?php echo $text_enabled; ?></option>
                    <option value="0" <?php echo !$colibrix_gateway_debug_mode ? 'selected="selected"' : ''; ?>><?php echo $text_disabled; ?></option>
                  </select>
                </div>
              </div>
            </div>
            <div class="tab-pane" id="tab-statuses">
              <div class="form-group">
                <label class="col-sm-2 control-label" for="input-pending-status"><?php echo $entry_pending_status; ?></label>
                <div class="col-sm-10">
                  <select name="colibrix_gateway_pending_status_id" id="input-pending-status" class="form-control">
                    <?php foreach ($order_statuses as $order_status) { ?>
                    <option value="<?php echo (int)$order_status['order_status_id']; ?>" <?php echo ((int)$order_status['order_status_id'] === (int)$colibrix_gateway_pending_status_id) ? 'selected="selected"' : ''; ?>><?php echo $esc($order_status['name']); ?></option>
                    <?php } ?>
                  </select>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-2 control-label" for="input-paid-status"><?php echo $entry_paid_status; ?></label>
                <div class="col-sm-10">
                  <select name="colibrix_gateway_paid_status_id" id="input-paid-status" class="form-control">
                    <?php foreach ($order_statuses as $order_status) { ?>
                    <option value="<?php echo (int)$order_status['order_status_id']; ?>" <?php echo ((int)$order_status['order_status_id'] === (int)$colibrix_gateway_paid_status_id) ? 'selected="selected"' : ''; ?>><?php echo $esc($order_status['name']); ?></option>
                    <?php } ?>
                  </select>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-2 control-label" for="input-failed-status"><?php echo $entry_failed_status; ?></label>
                <div class="col-sm-10">
                  <select name="colibrix_gateway_failed_status_id" id="input-failed-status" class="form-control">
                    <?php foreach ($order_statuses as $order_status) { ?>
                    <option value="<?php echo (int)$order_status['order_status_id']; ?>" <?php echo ((int)$order_status['order_status_id'] === (int)$colibrix_gateway_failed_status_id) ? 'selected="selected"' : ''; ?>><?php echo $esc($order_status['name']); ?></option>
                    <?php } ?>
                  </select>
                </div>
              </div>
            </div>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>
<?php echo $footer; ?>
