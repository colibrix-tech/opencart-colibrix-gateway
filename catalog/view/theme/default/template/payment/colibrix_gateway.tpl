<?php foreach ($methods as $method) { ?>
<form action="<?php echo $action; ?>" method="post" class="colibrix-gateway-form" style="margin-bottom:10px;">
  <input type="hidden" name="method" value="<?php echo htmlspecialchars($method['code'], ENT_QUOTES, 'UTF-8'); ?>" />
  <input type="hidden" name="expires" value="<?php echo (int)$method['expires']; ?>" />
  <input type="hidden" name="nonce" value="<?php echo htmlspecialchars($method['nonce'], ENT_QUOTES, 'UTF-8'); ?>" />
  <input type="hidden" name="token" value="<?php echo htmlspecialchars($method['token'], ENT_QUOTES, 'UTF-8'); ?>" />
  <?php if (!empty($method['description'])) { ?>
  <p><?php echo htmlspecialchars($method['description'], ENT_QUOTES, 'UTF-8'); ?></p>
  <?php } ?>
  <div class="buttons">
    <div class="pull-right">
      <button type="submit" class="btn btn-primary" data-loading-text="<?php echo htmlspecialchars($text_redirecting, ENT_QUOTES, 'UTF-8'); ?>">
        <?php echo htmlspecialchars($method['title'], ENT_QUOTES, 'UTF-8'); ?>
      </button>
    </div>
  </div>
  <div class="clearfix"></div>
</form>
<?php } ?>
<script type="text/javascript"><!--
$('.colibrix-gateway-form').on('submit', function() {
  var button = $(this).find('button[type="submit"]');
  button.button('loading');
});
//--></script>
