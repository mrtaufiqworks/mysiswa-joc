<!-- ========================================== -->
<!--  POPUP HUBUNGI SEKRETARIAT                 -->
<!-- ========================================== -->
<div id="contactModal" style="display:flex; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:9999; align-items:center; justify-content:center; backdrop-filter:blur(3px);">
    <div style="background:#fff; max-width:450px; width:90%; padding:30px 28px; box-shadow:0 20px 60px rgba(0,0,0,0.3); text-align:center; position:relative; animation:fadeInUp 0.4s ease;">
        
        <!-- CLOSE BUTTON -->
        <button onclick="closeModal()" style="position:absolute; top:12px; right:18px; background:none; border:none; font-size:28px; color:#999; cursor:pointer; line-height:1; padding:0;">&times;</button>
        
        <!-- ICON -->
        <div style="font-size:48px; margin-bottom:10px;">📧</div>
        
        <!-- TITLE -->
        <h3 style="margin:0 0 12px 0; color:var(--primary); font-weight:600;">MAKLUMAN PENTING</h3>
        
        <!-- MESSAGE -->
        <p style="font-size:15px; color:#333; line-height:1.6; margin:0 0 8px 0;">
            Permohonan jawatan perlu dibuat di laman sesawang baharu <a href="https://joc.mohe.gov.my">https://joc.mohe.gov.my</a> BERMULA 19 Oktober 2026. Tiada lagi permohonan jawatan di sistem lama (yang sedang digunakan) ini.
        </p>
        <!--<p style="font-size:18px; font-weight:700; color:var(--primary); margin:5px 0 15px 0;">
            <a href="mailto:sekretariat@example.com" style="color:var(--primary); text-decoration:none;">sekretariat@example.com</a>
        </p>-->
        
        <!-- BUTTON -->
        <button onclick="closeModal()" style="background:var(--primary); color:#fff; border:none; padding:10px 35px; border-radius:50px; font-size:14px; font-weight:600; cursor:pointer; transition:0.2s;">Faham, Terima Kasih</button>
    </div>
</div>

<style>
@keyframes fadeInUp {
    from { opacity:0; transform:translateY(30px); }
    to { opacity:1; transform:translateY(0); }
}
</style>

<script>
function closeModal() {
    var modal = document.getElementById('contactModal');
    if (modal) {
        modal.style.transition = 'opacity 0.3s ease';
        modal.style.opacity = '0';
        setTimeout(function() {
            modal.style.display = 'none';
        }, 300);
    }
}
</script>