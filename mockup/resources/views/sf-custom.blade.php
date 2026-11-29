<style>
/* StockForest: compact UI overrides */

/* Stats cards: giảm padding, chữ số nhỏ hơn 1 cấp */
.fi-wi-stats-overview-stat { padding: 1rem 1.25rem !important; }
.fi-wi-stats-overview-stat-value { font-size: 2rem !important; line-height: 2.5rem !important; }
.fi-wi-stats-overview-stat-content { gap: .25rem !important; }

/* Table cells: hàng sát hơn */
.fi-ta-cell { padding-top: .5rem !important; padding-bottom: .5rem !important; }

/* Page header: bớt padding trên */
.fi-simple-page .fi-header, .fi-page .fi-header { padding-top: 1.25rem !important; }

/* Widget wrapper: bớt khoảng cách giữa header và nội dung */
.fi-wi-tbl .fi-wi { padding: 0 !important; }

/* Subheading: nhỏ, rõ ràng, không lẫn với title */
.fi-header-subheading {
    font-size: .8rem !important;
    color: var(--gray-500) !important;
    margin-top: .15rem !important;
    line-height: 1.4 !important;
}
.dark .fi-header-subheading { color: var(--gray-400) !important; }
</style>
