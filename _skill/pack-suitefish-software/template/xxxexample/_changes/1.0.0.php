<?php
	// "What is new" in this version. The file name is the version. One line of plain text per change.
	if(!is_array(@$object)) { @http_response_code(404); Header("Location: ../"); exit(); }

	$x = array();
	$x["title"] = "Version 1.0.0";
	$x["rows_counter"] = 0;
	$x["rows"] = array();
		$x["rows"][$x["rows_counter"]++] = "REPLACE-ME First release.";
