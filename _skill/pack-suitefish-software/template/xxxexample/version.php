<?php
	/*	Describes the module. The Suitefish client and the web interface only READ this file as text, they never run it.
		So write every value on one line, in the same way as below, with double quotes.
		No quotes and no backslashes inside a text, no texts put together with a dot, and no example lines in comments.
		See references/module-format.md of the skill for every field. */

	// Do not show this file on a web server.
	if(!is_array(@$object)) { @http_response_code(404); Header("Location: ../"); exit(); }

	$x = array();

	// ---- Mandatory for Windows software ----

	// Unique and forever: the same as the folder name. Letters, digits, - and _, better not more than 15.
	// Without a registered name it starts with xxx. A leading _ is only for official Suitefish modules.
	$x["rname"]               = "xxxexample";
	// 2 to 4 numbers. Has to be higher in every release, otherwise nobody gets the update.
	$x["version"]             = "1.0.0";
	$x["name"]                = "REPLACE-ME Name";
	$x["description"]         = "REPLACE-ME What it does, for whom, and what it needs (for example .NET 8 Desktop Runtime).";
	// 4 = Windows software. Always 4 here.
	$x["type"]                = 4;
	// The file that "Start" opens, relative to this folder.
	$x["software_executable"] = "start.cmd";

	// ---- Shown in the store. Can be false. ----

	$x["author"]              = "REPLACE-ME";
	$x["license"]             = "gplv3";
	$x["mail"]                = false;
	$x["website"]             = false;
	$x["documentation"]       = false;
	$x["github"]              = false;
	$x["video"]               = false;

	// ---- For the Suitefish CMS. The Windows client does not use these. ----

	$x["lang"]                = array("en", "de");
	$x["build"]               = false;
	$x["custom_update_server"]= false;
	$x["cms_version_min"]     = "8.10.100";
	$x["dependencies"]        = false;
	$x["conflicts"]           = false;
	$x["parent_rname"]        = false;
