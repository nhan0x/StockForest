<script>
    // Tính ô Tổng trên màn Đếm kho ngay khi gõ: giống DotKiem::tinhThung() và tinhSoLe() ở máy chủ.
    window.dkTinh = function (thung, le) {
        thung = (thung || '').trim().replace(/[×X*]/g, 'x').replace(/\s*([x+])\s*/g, '$1');
        le = (le || '').trim();
        if (thung === '' && le === '') return '';
        let a = 0, b = 0;
        if (thung !== '') {
            if (!/^\d{1,4}(?:x\d{1,4})?(?:\+\d{1,4}(?:x\d{1,4})?)*$/.test(thung)) return null;
            a = thung.split('+').reduce((s, h) => s + h.split('x').reduce((p, n) => p * Number(n), 1), 0);
        }
        if (le !== '') {
            if (!/^\d{1,5}$/.test(le)) return null;
            b = Number(le);
        }
        return a + b;
    };
</script>
