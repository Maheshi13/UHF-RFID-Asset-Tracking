
<?php
$currentPage = basename($_SERVER['PHP_SELF']);
?>

<div class="sidebar">

    <div class="sidebar-brand">
        <div class="brand-icon">
            <i class="bi bi-cpu-fill"></i>
        </div>

        <div>
            <h4>UHF RFID </h4>
            <p>Asset Tracking System</p>
        </div>
    </div>

    <div class="sidebar-divider"></div>

    <p class="menu-heading">MAIN MENU</p>

    <a href="/slt-asset-tracking/index.php"
       class="<?php echo $currentPage === 'index.php' ? 'active' : ''; ?>">
        <i class="bi bi-grid-1x2-fill"></i>
        <span>Dashboard</span>
    </a>

    <a href="/slt-asset-tracking/pages/assets.php"
       class="<?php echo $currentPage === 'assets.php' || $currentPage === 'add_asset.php' || $currentPage === 'edit_asset.php' ? 'active' : ''; ?>">
        <i class="bi bi-box-seam"></i>
        <span>Asset Management</span>
    </a>

    <a href="/slt-asset-tracking/pages/rfid_cards.php"
       class="<?php echo in_array($currentPage, ['rfid_cards.php', 'add_rfid.php']) ? 'active' : ''; ?>">
        <i class="bi bi-credit-card-2-front"></i>
        <span>RFID Card Management</span>
    </a>

    <a href="/slt-asset-tracking/pages/live_tracking.php"
       class="<?php echo $currentPage === 'live_tracking.php' ? 'active' : ''; ?>">
        <i class="bi bi-broadcast"></i>
        <span>Live Tracking</span>
    </a>

    <a href="/slt-asset-tracking/pages/tracking_history.php"
       class="<?php echo $currentPage === 'tracking_history.php' ? 'active' : ''; ?>">
        <i class="bi bi-clock-history"></i>
        <span>Tracking History</span>
    </a>

    <a href="/slt-asset-tracking/pages/reports.php"
       class="<?php echo $currentPage === 'reports.php' ? 'active' : ''; ?>">
        <i class="bi bi-file-earmark-bar-graph"></i>
        <span>Reports</span>
    </a>

    <div class="sidebar-footer">
        <i class="bi bi-shield-check"></i>
        <span>SLT Asset Tracking</span>
    </div>

</div>
