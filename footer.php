		</div>
	</main>

	<script>
		(function(){
			var b = document.body;
			var nb = document.getElementById('navBtn'), sc = document.getElementById('scrim');
			if(nb){ nb.addEventListener('click', function(){ b.classList.toggle('nav-open'); }); }
			if(sc){ sc.addEventListener('click', function(){ b.classList.remove('nav-open'); }); }
			Array.prototype.forEach.call(document.querySelectorAll('[data-filter]'), function(inp){
				var t = document.getElementById(inp.getAttribute('data-filter'));
				inp.addEventListener('input', function(){
					var q = inp.value.toLowerCase();
					Array.prototype.forEach.call(t.querySelectorAll('tbody tr[data-row]'), function(tr){
						tr.style.display = tr.textContent.toLowerCase().indexOf(q) > -1 ? '' : 'none';
					});
				});
			});
		})();
	</script>
</body>
</html>
