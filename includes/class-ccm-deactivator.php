<?php

class CCM_Deactivator {

	public static function deactivate() {
		flush_rewrite_rules();
	}
}