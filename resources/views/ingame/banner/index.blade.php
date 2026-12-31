<html>
<head>
<style type="text/css">
html, body {margin:0px;padding:0px;}
</style>
</head>
<body>
@foreach($banners as $banner)
    @if(!empty($banner['url']))
        <a href="{{ $banner['url'] }}" target="blank"><img src="{{ $banner['image'] }}" border="0"></a>
    @else
        <img src="{{ $banner['image'] }}" border="0">
    @endif
@endforeach
</body>
</html>

<!-- Save Original gameBanner/ -->
<!-- Banner -->
<!--
<html>
<head>
<style type="text/css">
html, body {margin:0px;padding:0px;}
</style>
<script type="text/javascript">
function swf(argSRC, argWIDTH, argHEIGHT, argID, argWMODE) {
	var contents = '<object classid="clsid:D27CDB6E-AE6D-11cf-96B8-444553540000" id="' + argID  + '" codebase="http://download.macromedia.com/pub/shockwave/cabs/flash/swflash.cab#version=8,0,0,0" width="' + argWIDTH + '" height="' +argHEIGHT +'">';
	contents +='<param name="allowScriptAccess" value="always" />';
	contents += '<param name="menu" value="false">';
	contents += '<param name="wmode" value="transparent">';
	contents += '<param name="movie" value="' + argSRC + '">';
    contents += '<param name="quality" value="high">';
    contents += '<embed src="' + argSRC + '" quality="high" pluginspage="http://www.macromedia.com/go/getflashplayer" ';
	if (typeof(argWMODE) == "undefined") {
		contents += ' wmode="transparent" ';
	} else {
		contents += ' wmode="' + argWMODE + '" ';
	}
	contents += ' type="application/x-shockwave-flash" width="' + argWIDTH + '" height="' + argHEIGHT +'"></embed></object>';
	document.write(contents);
}
function mainBannerPopup(){
	var surl = "http://www.joymax.com/silkroad/property_front.aspx?workURL=http://silkroadcp.joymax.com/popup/20120529/index.asp";
	var sname = "main_popup";
	var popupOptions = "left=0,top=0,width=900,height=700,toolbar=no,status=no,scrollbars=no,resizable=no,menubar=no";
	window.open(surl, sname, popupOptions);
}
</script>

</head>
<body>
    -->
	<!--
	<a href="http://www.joymax.com/silkroad/property_front.aspx?workurl=http://silkroadcp.joymax.com/sro_board/fmboard/fm_board.aspx?bID=SB_Inform^sID=1^Num=24352^show_num=24352" target="blank">
	<img src="http://img.joymax.com/property/silkroad/silkroadonline_3/ntg_img/gameBanner_img/launcher_banner_20220322_02.jpg" border="0"></a>
	<a href="http://www.joymax.com/silkroad/property_front.aspx?workurl=http://silkroadcp.joymax.com/sro_board/fmboard/fm_board.aspx?bID=SB_Inform^sID=1^Num=24353^show_num=24353" target="blank">
	<img src="http://img.joymax.com/property/silkroad/silkroadonline_3/ntg_img/gameBanner_img/launcher_banner_20220419.jpg" border="0"></a>
	<a href="http://www.joymax.com/silkroad/property_front.aspx?workurl=http://silkroadcp.joymax.com/sro_board/fmboard/fm_board.aspx?bID=SB_Inform^sID=1^Num=24357^show_num=24357" target="blank">
	<img src="http://img.joymax.com/property/silkroad/silkroadonline_3/ntg_img/gameBanner_img/launcher_banner_20220524.jpg" border="0"></a>
	<a href="http://www.joymax.com/silkroad/property_front.aspx?workurl=http://silkroadcp.joymax.com/sro_board/fmboard/fm_board.aspx?bID=SB_Inform^sID=1^Num=24359^show_num=24359" target="blank">
	<img src="http://img.joymax.com/property/silkroad/silkroadonline_3/ntg_img/gameBanner_img/launcher_banner_20220621.jpg" border="0"></a>
	<a href="http://www.joymax.com/silkroad/property_front.aspx?workurl=http://silkroadcp.joymax.com/sro_board/fmboard/fm_board.aspx?bID=SB_Inform^sID=1^Num=24361^show_num=24361" target="blank">
	<img src="http://img.joymax.com/property/silkroad/silkroadonline_3/ntg_img/gameBanner_img/launcher_banner_20220726.jpg" border="0"></a>
	<a href="http://www.joymax.com/silkroad/property_front.aspx?workurl=http://silkroadcp.joymax.com/sro_board/fmboard/fm_board.aspx?bID=SB_Inform^sID=1^Num=24363^show_num=24363" target="blank">
	<img src="http://img.joymax.com/property/silkroad/silkroadonline_3/ntg_img/gameBanner_img/launcher_banner_20220823.jpg" border="0"></a>
	<a href="http://www.joymax.com/silkroad/property_front.aspx?workurl=http://silkroadcp.joymax.com/sro_board/fmboard/fm_board.aspx?bID=SB_Inform^sID=1^Num=24369^show_num=24369" target="blank">
	<img src="http://img.joymax.com/property/silkroad/silkroadonline_3/ntg_img/gameBanner_img/launcher_banner_20220920.jpg" border="0"></a>
	-->
<!--
<a href="http://www.joymax.com/silkroad/property_front.aspx?workurl=http://silkroadcp.joymax.com/sro_board/fmboard/fm_board.aspx?bID=SB_Inform^sID=1^Num=24370^show_num=24370" target="blank">
    <img src="property/silkroad/silkroadonline_3/ntg_img/gameBanner_img/launcher_banner_20221018.jpg" border="0"></a>


</body>
</html>
-->

<!-- clint_ending -->
<!--
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
<meta name="Keywords" content="silkroad, silkroadonline, joymax, onlinesilkroad, silkroad-online" />
<title></title>
<style>
/* Reset CSS
    Eric Meyer's v1.0 | 20080212(http://meyerweb.com/eric/tools/css/reset/)
*/
html, body, div, span, applet, object, iframe,
h1, h2, h3, h4, h5, h6, p, blockquote, pre,
a, abbr, acronym, address, big, cite, code,
del, dfn, em, font, img, ins, kbd, q, s, samp,
small, strike, strong, sub, sup, tt, var,
b, u, i, center,
dl, dt, dd, ol, ul, li,
fieldset, form, label, legend,
table, caption, tbody, tfoot, thead, tr, th, td {
    margin:0;
    padding:0;
    border:0;
    outline:0;
    font-size:100%;
    vertical-align:baseline;
    background:transparent;
}
body {line-height:1;}
ol, ul {list-style:none;}
blockquote, q {quotes:none;}
blockquote:before, blockquote:after,
q:before, q:after {
    content:'';
    content:none;
}

/* remember to define focus styles! */
:focus {outline:0;}

/* remember to highlight inserts somehow! */
ins {text-decoration:none;}
del {text-decoration:line-through;}

/* tables still need 'cellspacing="0"' in the markup */
table {border-collapse:collapse; border-spacing:0;}

/* // Reset CSS */
.ending { position:relative; width:550px; height:300px; }
.ending a { position:absolute; bottom:17px; left:128px; display:inline-block; }
</style>
</head>
<body>
-->
<!-- popUp size : 550px * 300px -->
<!--
<div class="ending">
    <img src="property/silkroad/silkroadonline_3/ntg_img/gameBanner_img/SRO-ending.jpg" alt="Where 290,000 Silkroad facebook community finds their latest news, tips, and events." title="Where 290,000 Silkroad facebook community finds their latest news, tips, and events." />
    <a href="http://bit.ly/Silkroad_FB_ins" target="_blank">
        <img src="property/silkroad/silkroadonline_3/ntg_img/gameBanner_img/btn_facebook.jpg" alt="Go to facebook & Press Like" title="Go to facebook & Press Like" />
    </a>
</div>
</body>
</html>
-->
